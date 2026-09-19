<?php

namespace App\Repositories;

use App\enums\BillType;
use App\enums\ExpenseKind;
use App\Traits\DateTimeTrait;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * تقرير الأرباح (§2.12) — كل الحسابات ضمن الفترة [from, to]:
 *
 * sales_revenue   = Σ (quantity × price − discount)  لسطور فواتير 'زبون عام' / 'زبون خاص'
 * returns_revenue = Σ (quantity × price)             لسطور مرتجعات البيع (المستقلة والقديمة)
 * cogs            = Σ (quantity × cost)              لسطور البيع
 * returns_cogs    = Σ (quantity × cost)              لسطور المرتجعات
 *
 * net_revenue  = sales_revenue − returns_revenue
 * net_cogs     = cogs − returns_cogs
 * gross_profit = net_revenue − net_cogs
 * expenses     = Σ expenses.value حيث kind='مصروف' فقط — السحب ليس مصروفاً ولا يُطرح من الربح
 * net_profit   = gross_profit − expenses
 *
 * unknown_cost_lines = عدد سطور البيع/المرتجع التي cost فيها null أو 0 (تُحتسب تكلفتها صفراً).
 *
 * المرتجع القديم المرتبط بفاتورة 'مورد' ليس مرتجع بيع (هو إرجاع بضاعة للمورد)،
 * فلا يدخل في الإيراد ولا في التكلفة هنا.
 *
 * movements: سطور البيع (type='مبيع') + سطور المرتجع (type='مرتجع'، revenue/cost/profit سالبة)
 *            + المصاريف (type='مصروف'، revenue=0، cost=value، profit=−value) — مرتبة created_at تصاعدياً.
 *
 * كل الاستعلامات مقيّدة صراحةً بـ store_id (لا اعتماد على الـ global scope وحده).
 */
class ProfitReportRepository
{
    use DateTimeTrait;

    private const NO_CONTACT_NAME = 'زبون عام';

    public function getProfitsReport(string $from, string $to): array
    {
        $store_id = $this->storeId();

        $sales_revenue = 0.0;
        $cogs = 0.0;
        $returns_revenue = 0.0;
        $returns_cogs = 0.0;
        $expenses_total = 0.0;
        $unknown_cost_lines = 0;

        $sales_movements = [];
        foreach ($this->salesLines($store_id, $from, $to) as $line) {
            $quantity = (int) $line->quantity;
            $price = (float) $line->price;
            $discount = (float) ($line->discount ?? 0);
            $unit_cost = $line->cost === null ? 0.0 : (float) $line->cost;
            if ($unit_cost == 0.0) {
                $unknown_cost_lines++;
            }

            $revenue = $quantity * $price - $discount;
            $cost = $quantity * $unit_cost;
            $sales_revenue += $revenue;
            $cogs += $cost;

            $sales_movements[] = [
                'type' => 'مبيع',
                'document_id' => (int) $line->document_id,
                'created_at' => $this->getDateTime($line->created_at),
                'contact_name' => $line->contact_name ?? self::NO_CONTACT_NAME,
                'product_name' => $line->product_name,
                'quantity' => $quantity,
                'price' => $this->money($price),
                'discount' => $this->money($discount),
                'revenue' => $this->money($revenue),
                'cost' => $this->money($cost),
                'profit' => $this->money($revenue - $cost),
                'note' => $line->note,
            ];
        }

        $return_movements = [];
        foreach ($this->returnLines($store_id, $from, $to) as $line) {
            $quantity = (int) $line->quantity;
            $price = (float) $line->price;
            $unit_cost = $line->cost === null ? 0.0 : (float) $line->cost;
            if ($unit_cost == 0.0) {
                $unknown_cost_lines++;
            }

            $revenue = $quantity * $price;
            $cost = $quantity * $unit_cost;
            $returns_revenue += $revenue;
            $returns_cogs += $cost;

            // المرتجع يعكس البيع: الإيراد والتكلفة والربح بالسالب
            $return_movements[] = [
                'type' => 'مرتجع',
                'document_id' => (int) $line->document_id,
                'created_at' => $this->getDateTime($line->created_at),
                'contact_name' => $line->contact_name ?? self::NO_CONTACT_NAME,
                'product_name' => $line->product_name,
                'quantity' => $quantity,
                'price' => $this->money($price),
                'discount' => 0.0,
                'revenue' => $this->money(-$revenue),
                'cost' => $this->money(-$cost),
                'profit' => $this->money(-($revenue - $cost)),
                'note' => $line->note,
            ];
        }

        $expense_movements = [];
        foreach ($this->expenseRows($store_id, $from, $to) as $expense) {
            $value = (float) $expense->value;
            $expenses_total += $value;

            $expense_movements[] = [
                'type' => 'مصروف',
                'document_id' => (int) $expense->id,
                'created_at' => $this->getDateTime($expense->created_at),
                'contact_name' => null,
                'product_name' => null,
                'quantity' => 0,
                'price' => 0.0,
                'discount' => 0.0,
                'revenue' => 0.0,
                'cost' => $this->money($value),
                'profit' => $this->money(-$value),
                'note' => $expense->note,
            ];
        }

        $movements = array_merge($sales_movements, $return_movements, $expense_movements);

        // صيغة التاريخ Y-m-d H:i:s مرتبة أبجدياً = مرتبة زمنياً.
        // usort مستقر في PHP 8: عند تساوي الوقت يبقى الترتيب مبيع ← مرتجع ← مصروف وسطور المستند متتالية.
        usort($movements, function ($first, $second) {
            return strcmp($first['created_at'], $second['created_at']);
        });

        // المشتقّات تُحسب من القيم المقرّبة حتى يبقى الملخص متّسقاً مع ما يُعرض
        $sales_revenue = $this->money($sales_revenue);
        $returns_revenue = $this->money($returns_revenue);
        $cogs = $this->money($cogs);
        $returns_cogs = $this->money($returns_cogs);
        $expenses_total = $this->money($expenses_total);

        $net_revenue = $this->money($sales_revenue - $returns_revenue);
        $net_cogs = $this->money($cogs - $returns_cogs);
        $gross_profit = $this->money($net_revenue - $net_cogs);
        $net_profit = $this->money($gross_profit - $expenses_total);

        return [
            'summary' => [
                'sales_revenue' => $sales_revenue,
                'returns_revenue' => $returns_revenue,
                'net_revenue' => $net_revenue,
                'cogs' => $cogs,
                'returns_cogs' => $returns_cogs,
                'net_cogs' => $net_cogs,
                'gross_profit' => $gross_profit,
                'expenses' => $expenses_total,
                'net_profit' => $net_profit,
                'unknown_cost_lines' => $unknown_cost_lines,
            ],
            'movements' => $movements,
        ];
    }

    /* ------------------------------ الاستعلامات ------------------------------ */

    /**
     * سطور البيع: فواتير 'زبون عام' و'زبون خاص' فقط.
     * اسم المنتج يُجلب حتى لو كان محذوفاً ناعماً (DB::table لا يطبّق SoftDeletes).
     */
    private function salesLines(int $store_id, string $from, string $to)
    {
        return DB::table('bill_items')
            ->join('bills', 'bills.id', '=', 'bill_items.bill_id')
            ->leftJoin('contacts', 'contacts.id', '=', 'bills.contact_id')
            ->leftJoin('products', 'products.id', '=', 'bill_items.product_id')
            ->where('bill_items.store_id', $store_id)
            ->where('bills.store_id', $store_id)
            ->whereIn('bills.type', [
                BillType::PUBLIC_CUSTOMER->value,
                BillType::PRIVATE_CUSTOMER->value,
            ])
            ->where('bills.created_at', '>=', $from)
            ->where('bills.created_at', '<=', $to)
            ->select([
                'bill_items.id',
                'bill_items.quantity',
                'bill_items.price',
                'bill_items.discount',
                'bill_items.cost',
                'bills.id as document_id',
                'bills.created_at',
                'bills.note',
                'contacts.name as contact_name',
                'products.name as product_name',
            ])
            ->orderBy('bills.created_at')
            ->orderBy('bills.id')
            ->orderBy('bill_items.id')
            ->get();
    }

    /**
     * سطور مرتجعات البيع: كل المرتجعات المستقلة (bill_id = null) والقديمة المرتبطة
     * بفواتير 'زبون عام'/'زبون خاص'. المرتجع القديم لفاتورة 'مورد' مستبعد (ليس مرتجع بيع).
     */
    private function returnLines(int $store_id, string $from, string $to)
    {
        return DB::table('bill_return_items')
            ->join('bill_returns', 'bill_returns.id', '=', 'bill_return_items.bill_return_id')
            ->leftJoin('bills', 'bills.id', '=', 'bill_returns.bill_id')
            ->leftJoin('contacts', 'contacts.id', '=', 'bill_returns.contact_id')
            ->leftJoin('products', 'products.id', '=', 'bill_return_items.product_id')
            ->where('bill_return_items.store_id', $store_id)
            ->where('bill_returns.store_id', $store_id)
            ->where(function ($query) {
                $query->whereNull('bills.id')
                    ->orWhere('bills.type', '!=', BillType::SUPPLIER->value);
            })
            ->where('bill_returns.created_at', '>=', $from)
            ->where('bill_returns.created_at', '<=', $to)
            ->select([
                'bill_return_items.id',
                'bill_return_items.quantity',
                'bill_return_items.price',
                'bill_return_items.cost',
                'bill_returns.id as document_id',
                'bill_returns.created_at',
                'bill_returns.note',
                'contacts.name as contact_name',
                'products.name as product_name',
            ])
            ->orderBy('bill_returns.created_at')
            ->orderBy('bill_returns.id')
            ->orderBy('bill_return_items.id')
            ->get();
    }

    /**
     * المصاريف فقط (kind='مصروف') — حركات السحب خارج تقرير الأرباح.
     */
    private function expenseRows(int $store_id, string $from, string $to)
    {
        return DB::table('expenses')
            ->where('store_id', $store_id)
            ->where('kind', ExpenseKind::EXPENSE->value)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<=', $to)
            ->select(['id', 'value', 'note', 'created_at'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /* ------------------------------ أدوات ------------------------------ */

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
