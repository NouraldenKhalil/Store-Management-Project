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
        $this->categoryRepository->delete($category);
        return $this->sendResponse([], 'تم حذف الصنف بنجاح');
    }

    public function getCategories()
    {
        $paginatedData = $this->categoryRepository->getPaginatedData();

        $data = [
            'categories' => CategoryResource::collection($paginatedData),
            'nextPageUrl' => $paginatedData->nextPageUrl(),
            'previousPageUrl' => $paginatedData->previousPageUrl(),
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
            'nextPageUrl' => $paginatedResults->nextPageUrl(),
            'previousPageUrl' => $paginatedResults->previousPageUrl(),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على نتائج البحث بنجاح'
        );
    }
}
