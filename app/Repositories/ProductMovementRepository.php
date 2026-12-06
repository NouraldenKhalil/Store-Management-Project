<?php

namespace App\Repositories;

use App\enums\BillType;
use App\Models\Product;
use App\Traits\DateTimeTrait;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * حركة المنتج (§2.11):
 *
 * سطور الفواتير:
 *   'زبون عام' / 'زبون خاص' → type='مبيع'  · stock_effect='out'
 *   'مورد'                   → type='شراء'  · stock_effect='in'
 *   total = quantity × price − discount
 *
 * سطور المرتجعات (المستقلة والقديمة):
 *   type='مرتجع' · stock_effect='in' · total = quantity × price (لا حسم على المرتجع)
 *   استثناء: مرتجع قديم لفاتورة 'مورد' أخرج البضاعة من المخزن فعلاً → stock_effect='out'
 *   حتى تبقى القائمة مطابقة لحركة المخزون الحقيقية.
 *
 * تعديلات الجرد:
 *   type='جرد' · source='adjustment' · stock_effect حسب إشارة الفرق · بلا قيمة مالية
 *
 * الملخص = تجميع للقائمة نفسها حسب النوع، فيتطابق دائماً مع ما يُعرض.
 * الترتيب: created_at تنازلياً. التاريخان اختياريان (بدونهما: كل الفترة).
 *
 * كل الاستعلامات مقيّدة صراحةً بـ store_id (لا اعتماد على الـ global scope وحده).
 */
class ProductMovementRepository
{
    use DateTimeTrait;

    private const NO_CONTACT_NAME = 'زبون عام';

    public function getProductMovements(Product $product, ?string $from, ?string $to): array
    {
        $store_id = $this->storeId();

        $sold_qty = 0;
        $purchased_qty = 0;
        $returned_qty = 0;
        $sales_value = 0.0;
        $purchases_value = 0.0;
        $movements = [];

        foreach ($this->billLines($product->id, $store_id, $from, $to) as $line) {
            $quantity = (int) $line->quantity;
            $price = (float) $line->price;
            $discount = (float) ($line->discount ?? 0);
            $total = $quantity * $price - $discount;
            $is_purchase = $line->bill_type == BillType::SUPPLIER->value;

            if ($is_purchase) {
                $purchased_qty += $quantity;
                $purchases_value += $total;
            } else {
                $sold_qty += $quantity;
                $sales_value += $total;
            }

            $movements[] = [
                'source' => 'bill',
                'document_id' => (int) $line->document_id,
                'type' => $is_purchase ? 'شراء' : 'مبيع',
                'bill_type' => $line->bill_type,
                'created_at' => $this->getDateTime($line->created_at),
                'contact_name' => $line->contact_name ?? self::NO_CONTACT_NAME,
                'quantity' => $quantity,
                'price' => $this->money($price),
                'discount' => $this->money($discount),
                'total' => $this->money($total),
                'stock_effect' => $is_purchase ? 'in' : 'out',
            ];
        }

        foreach ($this->returnLines($product->id, $store_id, $from, $to) as $line) {
            $quantity = (int) $line->quantity;
            $price = (float) $line->price;
            $total = $quantity * $price;
            $returned_qty += $quantity;

            // مرتجع قديم لفاتورة مورد = بضاعة خرجت للمورد
            $is_supplier_return = $line->parent_bill_type == BillType::SUPPLIER->value;

            $movements[] = [
                'source' => 'return',
                'document_id' => (int) $line->document_id,
                'type' => 'مرتجع',
                'bill_type' => null,
                'created_at' => $this->getDateTime($line->created_at),
                'contact_name' => $line->contact_name ?? self::NO_CONTACT_NAME,
                'quantity' => $quantity,
                'price' => $this->money($price),
                'discount' => 0.0,
                'total' => $this->money($total),
                'stock_effect' => $is_supplier_return ? 'out' : 'in',
            ];
        }

        $adjusted_qty = 0;
        foreach ($this->adjustmentLines($product->id, $store_id, $from, $to) as $line) {
            $difference = (int) $line->difference;
            $adjusted_qty += $difference;

            $movements[] = [
                'source' => 'adjustment',
                'document_id' => (int) $line->id,
                'type' => 'جرد',
                'bill_type' => null,
                'created_at' => $this->getDateTime($line->created_at),
                'contact_name' => $line->note ?: 'تعديل جرد',
                'quantity' => abs($difference),
                'price' => 0.0,
                'discount' => 0.0,
                'total' => 0.0,
                'stock_effect' => $difference > 0 ? 'in' : 'out',
                'old_quantity' => (int) $line->old_quantity,
                'new_quantity' => (int) $line->new_quantity,
            ];
        }

        // صيغة التاريخ Y-m-d H:i:s مرتبة أبجدياً = مرتبة زمنياً.
        // usort مستقر في PHP 8: سطور المستند الواحد تبقى بترتيب إدخالها.
        usort($movements, function ($first, $second) {
            $by_date = strcmp($second['created_at'], $first['created_at']);
            if ($by_date !== 0) {
                return $by_date;
            }
            return $second['document_id'] <=> $first['document_id'];
        });

        return [
            'product' => $this->productData($product, $store_id),
            'summary' => [
                'sold_qty' => $sold_qty,
                'purchased_qty' => $purchased_qty,
                'returned_qty' => $returned_qty,
                // صافي تعديلات الجرد: موجب = زيادة، سالب = نقص
                'adjusted_qty' => $adjusted_qty,
                'sales_value' => $this->money($sales_value),
                'purchases_value' => $this->money($purchases_value),
            ],
            'movements' => $movements,
        ];
    }

    /* ------------------------------ الاستعلامات ------------------------------ */

    private function billLines(int $product_id, int $store_id, ?string $from, ?string $to)
    {
        $query = DB::table('bill_items')
            ->join('bills', 'bills.id', '=', 'bill_items.bill_id')
            ->leftJoin('contacts', 'contacts.id', '=', 'bills.contact_id')
            ->where('bill_items.store_id', $store_id)
            ->where('bills.store_id', $store_id)
            ->where('bill_items.product_id', $product_id)
            ->select([
                'bill_items.id',
                'bill_items.quantity',
                'bill_items.price',
                'bill_items.discount',
                'bills.id as document_id',
                'bills.type as bill_type',
                'bills.created_at',
                'contacts.name as contact_name',
            ]);
        $this->applyPeriod($query, 'bills.created_at', $from, $to);

        return $query
            ->orderBy('bills.created_at', 'desc')
            ->orderBy('bills.id', 'desc')
            ->orderBy('bill_items.id')
            ->get();
    }

    private function returnLines(int $product_id, int $store_id, ?string $from, ?string $to)
    {
        $query = DB::table('bill_return_items')
            ->join('bill_returns', 'bill_returns.id', '=', 'bill_return_items.bill_return_id')
            ->leftJoin('bills', 'bills.id', '=', 'bill_returns.bill_id')
            ->leftJoin('contacts', 'contacts.id', '=', 'bill_returns.contact_id')
            ->where('bill_return_items.store_id', $store_id)
            ->where('bill_returns.store_id', $store_id)
            ->where('bill_return_items.product_id', $product_id)
            ->select([
                'bill_return_items.id',
                'bill_return_items.quantity',
                'bill_return_items.price',
                'bill_returns.id as document_id',
                'bill_returns.created_at',
                'bills.type as parent_bill_type',
                'contacts.name as contact_name',
            ]);
        $this->applyPeriod($query, 'bill_returns.created_at', $from, $to);

        return $query
            ->orderBy('bill_returns.created_at', 'desc')
            ->orderBy('bill_returns.id', 'desc')
            ->orderBy('bill_return_items.id')
            ->get();
    }

    private function adjustmentLines(int $product_id, int $store_id, ?string $from, ?string $to)
    {
        $query = DB::table('stock_adjustments')
            ->where('store_id', $store_id)
            ->where('product_id', $product_id)
            ->select(['id', 'old_quantity', 'new_quantity', 'difference', 'note', 'created_at']);
        $this->applyPeriod($query, 'stock_adjustments.created_at', $from, $to);

        return $query->orderBy('created_at', 'desc')->orderBy('id', 'desc')->get();
    }

    private function productData(Product $product, int $store_id): array
    {
        // الوحدة قد تكون محذوفة ناعماً — DB::table لا يستبعدها فيبقى اسمها ظاهراً
        $unit_name = DB::table('units')
            ->where('id', $product->unit_id)
            ->where('store_id', $store_id)
            ->value('name');

        return [
            'id' => (int) $product->id,
            'name' => $product->name,
            'quantity' => (int) $product->quantity,
            'price' => $this->money((float) $product->price),
            'cost_price' => $this->money((float) ($product->cost_price ?? 0)),
            'unit_name' => $unit_name,
        ];
    }

    /* ------------------------------ أدوات ------------------------------ */

    private function applyPeriod($query, string $column, ?string $from, ?string $to): void
    {
        if ($from !== null) {
            $query->where($column, '>=', $from);
        }
        if ($to !== null) {
            $query->where($column, '<=', $to);
        }
    }

    /**
     * تقريب لخانتين، مع تحويل -0.0 إلى 0.0 حتى لا يظهر "-0.0" في الـ JSON.
     */
    private function money(float $value): float
    {
        $rounded = round($value, 2);
        return $rounded == 0.0 ? 0.0 : $rounded;
    }

    private function storeId(): int
    {
        return (int) JWTAuth::user()->id;
    }
}
