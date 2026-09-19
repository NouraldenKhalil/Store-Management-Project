<?php

namespace App\Repositories;

use App\Models\Product;
use App\Traits\ImageTrait;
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
     * سعر التكلفة بالمتوسط المتحرك (§3.2) — يُستدعى لسطر شراء (فاتورة مورد) **قبل** زيادة المخزون.
     *
     *   stock_prev = max(quantity, 0)
     *   new_cost   = cost_prev == 0 ? unit_net
     *              : (stock_prev × cost_prev + qty × unit_net) / (stock_prev + qty)
     *
     * @param int   $qty     الكمية المشتراة (أو الزيادة Δ عند تعديل فاتورة مورد)
     * @param float $unitNet صافي سعر الوحدة بعد الحسم = (qty × price − discount) / qty
     */
    public function applyPurchaseCost(Product $product, int $qty, float $unitNet): void
    {
        if ($qty <= 0) {
            return;
        }

        $stockPrev = max((int) $product->quantity, 0);
        $costPrev = (float) ($product->cost_price ?? 0);

        $newCost = $costPrev == 0.0
            ? $unitNet
            : ($stockPrev * $costPrev + $qty * $unitNet) / ($stockPrev + $qty);

        $product->cost_price = $newCost;
        $product->save();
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
