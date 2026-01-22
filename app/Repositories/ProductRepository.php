<?php

namespace App\Repositories;

use App\Models\Product;
use App\Traits\ImageTrait;

class ProductRepository
{
    use ImageTrait;

    public function create(array $data)
    {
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

    public function delete(Product $product)
    {
        $this->deleteImages([$product->image]);
        return $product->delete();
    }

    public function getPaginatedData($category_id, $numberPerPage = 10)
    {
        $query = Product::with(['category', 'unit']);
        if ($category_id != null) {
            $query->where('category_id', $category_id);
        }
        return $query->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage)
            ->withQueryString();
    }

    public function search($category_id, string $keyword, $numberPerPage = 10)
    {
        $query = Product::with(['category', 'unit']);
        if ($category_id != null) {
            $query->where('category_id', $category_id);
        }
        return $query->where('name', 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage)
            ->withQueryString();
    }
}
