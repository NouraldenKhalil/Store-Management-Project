<?php

namespace App\Repositories;

use App\Models\Product;
use App\Traits\ImageTrait;

class ProductRepository
{
    use ImageTrait;

    public function create(array $data)
    {
        if(isset($data['image'])){
            $data['image'] = $this->uploadImage('product',$data['image']);
        }
        return Product::create($data);
    }

    public function update(array $data, Product $product) {
        if(isset($data['image'])){
            $data['image'] = $this->updateImage('product', $product, $data['image'], 'image');
        }
        return $product->update($data);
    }

    public function delete(Product $product) {
        $this->deleteImages([$product->image]);
        return $product->delete();
    }

    public function getPaginatedFilteredData(int $category_id, $numberPerPage = 10)
    {
        return Product::query()
            ->where('category_id', $category_id)
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage, ['id', 'name'])
            ->withQueryString();
    }

    public function getPaginatedData($numberPerPage = 10)
    {
        return Product::query()
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage, ['id', 'name'])
            ->withQueryString();
    }

    public function searchWithFilter(int $category_id, string $keyword, $numberPerPage = 10)
    {
        return Product::query()
            ->where('category_id', $category_id)
            ->where('name', 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage, ['id', 'name'])
            ->withQueryString();
    }

    public function search(string $keyword, $numberPerPage = 10)
    {
        return Product::query()
            ->where('name', 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage, ['id', 'name'])
            ->withQueryString();
    }
}
