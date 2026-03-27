<?php

namespace App\Repositories;

use App\Models\Category;
use Tymon\JWTAuth\Facades\JWTAuth;

class CategoryRepository
{
    public function create(array $data)
    {
        $data['store_id'] = JWTAuth::user()->id;
        return Category::create($data);
    }

    public function update(array $data, Category $category) {
        return $category->update($data);
    }

    public function delete(Category $category) {
        return $category->delete();
    }

    public function getAllCategories()
    {
        return Category::query()
            ->where('store_id', JWTAuth::user()->id)
            ->orderBy('name', 'asc')
            ->get();
    }

    public function search(string $keyword)
    {
        return Category::query()
            ->where('store_id', JWTAuth::user()->id)
            ->where('name', 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->get();
    }
}
