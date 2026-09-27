<?php

namespace App\Repositories;

use App\enums\BillType;
use App\Models\Product;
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
