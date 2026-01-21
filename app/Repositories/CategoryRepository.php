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

    public function getPaginatedData($numberPerPage = 10)
    {
        return Category::query()
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage, ['id', 'name'])
            ->withQueryString();
    }

    public function search(string $keyword, $numberPerPage = 10)
    {
        return Category::query()
            ->where('name', 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage, ['id', 'name'])
            ->withQueryString();
    }
}
