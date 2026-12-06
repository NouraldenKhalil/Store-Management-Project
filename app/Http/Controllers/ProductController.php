<?php

namespace App\Http\Controllers;

use App\Http\Requests\Product\BulkPricesRequest;
use App\Http\Requests\Product\GetProductMovementsRequest;
use App\Http\Requests\Product\GetProductsRequest;
use App\Http\Requests\Product\SearchProductsRequest;
use App\Http\Requests\Product\StockCountRequest;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    private ProductService  $productService;

    public function __construct(ProductService  $productService) {
        $this->productService = $productService;
    }
    public function index(getProductsRequest $request) {
        return $this->productService->getProducts($request->validated());
    }

    public function search(SearchProductsRequest $request){
        return $this->productService->searchProducts($request->validated());
    }

    public function store(StoreProductRequest $request) {
        return $this->productService->storeProduct($request->validated());
    }

    public function show(Product $product) {
        return $this->productService->getProduct($product);
    }

    public function update(UpdateProductRequest $request, Product $product) {
        return $this->productService->updateProduct($request->validated(), $product);
    }

    /**
     * تعديل أسعار عدة منتجات دفعة واحدة (§1.1).
     * المسار مسجَّل قبل POST /product/{product} وإلا التقطه مسار التعديل
     * فاعتبر الكلمة bulk-prices معرّفَ منتج.
     */
    public function bulkPrices(BulkPricesRequest $request) {
        return $this->productService->bulkUpdatePrices($request->validated());
    }

    public function stockCount(StockCountRequest $request) {
        return $this->productService->stockCount($request->validated());
    }

    public function destroy(Product $product) {
        return $this->productService->deleteProduct($product);
    }

    public function movements(GetProductMovementsRequest $request, Product $product) {
        return $this->productService->getProductMovements($request->validated(), $product);
    }

}
