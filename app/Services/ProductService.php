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

    public function __construct(ProductRepository $productRepository){
        $this->productRepository = $productRepository;
    }

    public function getProducts(array $inputs)
    {
        if (isset($inputs['category_id'])) {
            $paginatedData = $this->productRepository->getPaginatedFilteredData($inputs['category_id']);
        } else {
            $paginatedData = $this->productRepository->getPaginatedData();
        }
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
        if (isset($inputs['category_id'])) {
            $paginatedResults = $this->productRepository->searchWithFilter($inputs['category_id'], $inputs['keyword']);
        } else {
            $paginatedResults = $this->productRepository->search($inputs['keyword']);
        }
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
        $product = $product->load('category:id,name', 'unit:id,name');
        $data = [
            'product' => ProductResource::make($product),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على تفاصيل المنتج بنجاح'
        );
    }
}
