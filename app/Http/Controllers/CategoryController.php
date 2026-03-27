<?php

namespace App\Http\Controllers;

use App\Http\Requests\Category\SearchCategoryRequest;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Models\Category;
use App\Services\CategoryService;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Facades\JWTAuth;

class CategoryController extends Controller
{
    private CategoryService  $categoryService;

    public function __construct(CategoryService $categoryService) {
        $this->categoryService = $categoryService;
    }

    public function index() {
        return $this->categoryService->getCategories();
    }

    public function search(SearchCategoryRequest $request){
        return $this->categoryService->searchCategories($request->validated());
    }

    public function store(StoreCategoryRequest $request) {
        return $this->categoryService->storeCategory($request->validated());
    }

    public function update(UpdateCategoryRequest $request, Category $category) {
        return $this->categoryService->updateCategory($request->validated(), $category);
    }

    public function destroy(Category $category) {
        return $this->categoryService->deleteCategory($category);
    }
}
