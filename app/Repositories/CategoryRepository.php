<?php

namespace App\Repositories;

use App\Models\Category;

class CategoryRepository
{
    public function create(array $data)
    {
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
            ->orderBy('name', 'asc')
            ->get();
    }

    public function search(string $keyword)
    {
        return Category::query()
            ->where('name', 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->get();
    }
}
