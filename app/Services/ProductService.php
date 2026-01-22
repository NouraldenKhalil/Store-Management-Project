<?php

namespace App\Services;

use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Repositories\ProductRepository;
use App\Traits\ApiResponseTrait;

class ProductService
{
    use ApiResponseTrait;

    private ProductRepository $productRepository;

    public function __construct(ProductRepository $productRepository)
    {
        $this->productRepository = $productRepository;
    }

    public function getProducts(array $inputs)
    {
        $paginatedData = $this->productRepository->getPaginatedData(isset($inputs['category_id'])? $inputs['category_id'] : null);
        $data = [
            'products' => ProductResource::collection($paginatedData),
            'nextPageUrl' => $paginatedData->nextPageUrl(),
            'previousPageUrl' => $paginatedData->previousPageUrl(),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على البيانات بنجاح'
        );
    }

    public function searchProducts(array $inputs)
    {
        $paginatedResults = $this->productRepository->search(isset($inputs['category_id'])? $inputs['category_id'] : null, $inputs['keyword']);
        $data = [
            'products' => ProductResource::collection($paginatedResults),
            'nextPageUrl' => $paginatedResults->nextPageUrl(),
            'previousPageUrl' => $paginatedResults->previousPageUrl(),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على نتائج البحث بنجاح'
        );
    }

    public function storeProduct(array $inputs)
    {
        $this->productRepository->create($inputs);
        return $this->sendResponse([], 'تم إضافة المنتج بنجاح', 201);
    }

    public function updateProduct(array $inputs, Product $product)
    {
        $this->productRepository->update($inputs, $product);
        return $this->sendResponse([], 'تم تحديث بيانات المنتج بنجاح', 201);
    }

    public function deleteProduct(Product $product)
    {
        $this->productRepository->delete($product);
        return $this->sendResponse([], 'تم حذف المنتج بنجاح');
    }

    public function getProduct(Product $product)
    {
        $product = $product->load('category', 'unit');
        $data = [
            'product' => ProductResource::make($product),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على تفاصيل المنتج بنجاح'
        );
    }
}
