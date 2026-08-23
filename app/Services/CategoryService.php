<?php

namespace App\Services;

use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Repositories\CategoryRepository;
use App\Traits\ApiResponseTrait;

class CategoryService
{
    use ApiResponseTrait;

    private CategoryRepository $categoryRepository;

    public function __construct(CategoryRepository $categoryRepository)
    {
        $this->categoryRepository = $categoryRepository;
    }

    public function storeCategory(array $inputs)
    {
        $this->categoryRepository->create($inputs);
        return $this->sendResponse([], 'تم إضافة الصنف الجديد بنجاح', 201);
    }

    public function updateCategory(array $inputs, Category $category)
    {
        $this->categoryRepository->update($inputs, $category);
        return $this->sendResponse([], 'تم تحديث بيانات الصنف بنجاح', 201);
    }

    public function deleteCategory(Category $category)
    {
        $product_count = $category->products()->count();
        if($product_count > 0){
            return  $this->sendError("لا يمكن حذف الصنف لوجود منتجات مرتبطة به", 403);
        }
        $this->categoryRepository->delete($category);
        return $this->sendResponse([], 'تم حذف الصنف بنجاح');
    }

    public function getCategories()
    {
        $paginatedData = $this->categoryRepository->getAllCategories();

        $data = [
            'categories' => CategoryResource::collection($paginatedData),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على البيانات بنجاح'
        );
    }

    public function searchCategories(array $inputs)
    {
        $paginatedResults = $this->categoryRepository->search($inputs['keyword']);

        $data = [
            'categories' => CategoryResource::collection($paginatedResults),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على نتائج البحث بنجاح'
        );
    }
}
