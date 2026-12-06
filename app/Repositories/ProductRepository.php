<?php

namespace App\Repositories;

use App\enums\BillType;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Support\Tenant;
use App\Traits\ImageTrait;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Facades\JWTAuth;

class ProductRepository
{
    use ImageTrait;

    public function find(int $productId)
    {
        return Product::query()->find($productId);
    }
    public function create(array $data)
    {
        $data['store_id'] = JWTAuth::user()->id;
        if (isset($data['image'])) {
            $data['image'] = $this->uploadImage('product', $data['image']);
        }
        return Product::create($data);
    }

    public function update(array $data, Product $product)
    {
        if (isset($data['image'])) {
            $data['image'] = $this->updateImage('product', $product, $data['image'], 'image');
        }
        return $product->update($data);
    }

    public function update_quantity(int $value, Product $product) {
        $new_quantity = $product->quantity + $value;
        return $product->update(['quantity' => $new_quantity]);
    }

    /**
     * جلب المنتج لتعديل مخزونه/تكلفته داخل معاملة: يشمل المحذوف ناعماً (سطور فواتير قديمة
     * قد تشير إليه) ويقفل الصف حتى نهاية المعاملة لمنع تضارب الكميات.
     */
    public function findForStockUpdate(int $productId): ?Product
    {
        return Product::withTrashed()->lockForUpdate()->find($productId);
    }

    /**
     * سعر التكلفة = صافي سعر الوحدة في **أحدث سطر شراء موجود** للمنتج (§2.1) —
     * يستبدل المتوسط المرجَّح applyPurchaseCost نهائياً.
     *
     *   unit_net = (quantity × price − discount) / quantity
     *   «أحدث» = أكبر bills.created_at، ثم أكبر bills.id، ثم أكبر bill_items.id
     *             (الأخير يفصل بين سطرين لنفس المنتج داخل الفاتورة الواحدة).
     *
     * يُقرأ من قاعدة البيانات لا من السطر المكتوب (§2.2)، لذلك **يُستدعى بعد**
     * كتابة أو حذف سطور الفاتورة: هكذا يعود السعر إلى الشراء الأسبق عند حذف أحدث
     * فاتورة، ولا يطغى تعديلُ فاتورة قديمة على شراء أحدث منها.
     *
     * إن لم يبقَ للمنتج أي سطر شراء: لا تُمسّ cost_price (تبقى القيمة اليدوية).
     *
     * القراءة بـ DB::table (بلا global scopes) لأن المنتج وسطوره في متجر واحد أصلاً،
     * والكتابة عبر Product::withTrashed لتشمل المنتج المحذوف ناعماً.
     */
    public function refreshCostFromLastPurchase(int $productId): void
    {
        $line = DB::table('bill_items')
            ->join('bills', 'bills.id', '=', 'bill_items.bill_id')
            ->where('bill_items.product_id', $productId)
            ->where('bills.type', BillType::SUPPLIER->value)
            ->where('bill_items.quantity', '>', 0)
            ->orderByDesc('bills.created_at')
            ->orderByDesc('bills.id')
            ->orderByDesc('bill_items.id')
            ->select(['bill_items.quantity', 'bill_items.price', 'bill_items.discount'])
            ->first();

        if ($line === null) {
            return;
        }

        $quantity = (int) $line->quantity;
        if ($quantity <= 0) {
            return;
        }

        $unitNet = ($quantity * (float) $line->price - (float) $line->discount) / $quantity;

        Product::withTrashed()->whereKey($productId)->update(['cost_price' => $unitNet]);
    }

    /**
     * تعديل أسعار عدة منتجات دفعة واحدة (§1.1) — كل الطلب معاملة واحدة، فإن سقط
     * سطر لم يُكتب شيء منه إطلاقاً.
     *
     * يُكتب الحقل المُرسل فقط: الغائب (أو null) يُحذف من مصفوفة التعديل بدل أن
     * يُكتب null فوق القيمة المحفوظة — العمودان price و cost_price غير قابلين
     * لـ null في القاعدة أصلاً.
     *
     * **لا يُستدعى هنا** refreshCostFromLastPurchase: هذا تعديل يدوي صريح من
     * المستخدم ويجب أن يبقى كما أدخله، لا أن يعيده آخر سطر شراء.
     *
     * التعديل عبر Product::query() فيمرّ بـ global scope المتجر (عزل مزدوج مع
     * التحقق)، وبلا subquery على جدول products نفسه (خطأ MySQL 1093).
     *
     * @param array<int, array{id:int|string, price?:float|int|null, cost_price?:float|int|null}> $items
     * @return int عدد المنتجات التي كُتب لها سعر
     */
    /**
     * الجرد: يثبّت الكمية الفعلية لكل منتج ويسجّل الفرق في stock_adjustments.
     *
     * المنتج مقفل أثناء القراءة والكتابة فلا تضيع فاتورة تُحفظ بنفس اللحظة.
     * المنتج الذي لم تتغيّر كميته لا يُكتب ولا يُسجَّل (إعادة الطلب آمنة).
     *
     * @return array{adjusted:int, increase:int, decrease:int}
     */
    public function stockCount(array $items, ?string $note): array
    {
        return DB::transaction(function () use ($items, $note) {
            $result = ['adjusted' => 0, 'increase' => 0, 'decrease' => 0];
            $storeId = Tenant::id();

            foreach ($items as $item) {
                $product = Product::query()
                    ->whereKey((int) $item['id'])
                    ->lockForUpdate()
                    ->first();
                if ($product === null) {
                    continue;
                }

                $old = (int) $product->quantity;
                $new = (int) $item['quantity'];
                $difference = $new - $old;
                if ($difference === 0) {
                    continue;
                }

                $product->quantity = $new;
                $product->save();

                StockAdjustment::create([
                    'store_id' => $storeId ?? $product->store_id,
                    'product_id' => $product->id,
                    'old_quantity' => $old,
                    'new_quantity' => $new,
                    'difference' => $difference,
                    'note' => $note,
                ]);

                $result['adjusted']++;
                if ($difference > 0) {
                    $result['increase'] += $difference;
                } else {
                    $result['decrease'] += -$difference;
                }
            }

            return $result;
        });
    }

    public function bulkUpdatePrices(array $items): int
    {
        return DB::transaction(function () use ($items) {
            $updated = 0;

            foreach ($items as $item) {
                $attributes = [];

                // isset تتجاهل الغائب و null معاً: كلاهما «بلا تغيير»
                if (isset($item['price'])) {
                    $attributes['price'] = (float) $item['price'];
                }
                if (isset($item['cost_price'])) {
                    $attributes['cost_price'] = (float) $item['cost_price'];
                }

                if ($attributes === []) {
                    continue;
                }

                Product::query()->whereKey((int) $item['id'])->update($attributes);
                $updated++;
            }

            return $updated;
        });
    }

    public function delete(Product $product)
    {
        $this->deleteImages([$product->image]);
        return $product->delete();
    }

    public function getPaginatedData($category_id)
    {
        $query = Product::with(['category', 'unit'])
            ->where('store_id', JWTAuth::user()->id);
        if ($category_id != null) {
            $query->where('category_id', $category_id);
        }
        return $query->orderBy('name', 'asc')
            ->get();
    }

    public function search($category_id, string $keyword)
    {
        $query = Product::with(['category', 'unit'])
            ->where('store_id', JWTAuth::user()->id);
        if ($category_id != null) {
            $query->where('category_id', $category_id);
        }
        return $query->where('name', 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->get();
    }
}
