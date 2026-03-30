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
            ->cursorPaginate(10)
            ->withQueryString();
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
            ->cursorPaginate(10)
            ->withQueryString();
    }
}
