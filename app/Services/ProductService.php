<?php

namespace App\Services;

use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Repositories\ProductMovementRepository;
use App\Repositories\ProductRepository;
use App\Traits\ApiResponseTrait;
use Illuminate\Support\Carbon;
use Tymon\JWTAuth\Facades\JWTAuth;

class ProductService
{
    use ApiResponseTrait;

    private ProductRepository $productRepository;
    private ProductMovementRepository $productMovementRepository;

    public function __construct(
        ProductRepository $productRepository,
        ProductMovementRepository $productMovementRepository
    ) {
        $this->productRepository = $productRepository;
        $this->productMovementRepository = $productMovementRepository;
    }

    public function getProducts(array $inputs)
    {
        $paginatedData = $this->productRepository->getPaginatedData(isset($inputs['category_id'])? $inputs['category_id'] : null);
        $data = [
            'products' => ProductResource::collection($paginatedData),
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

    /**
     * تعديل أسعار عدة منتجات بطلب واحد (§1.1). التحقق ضمن BulkPricesRequest،
     * والكتابة كلها معاملة واحدة في المستودع.
     */
    public function stockCount(array $inputs)
    {
        $result = $this->productRepository->stockCount(
            $inputs['items'],
            isset($inputs['note']) && trim($inputs['note']) !== '' ? trim($inputs['note']) : null
        );

        return $this->sendResponse($result, 'تم حفظ الجرد بنجاح');
    }

    public function bulkUpdatePrices(array $inputs)
    {
        $updated = $this->productRepository->bulkUpdatePrices($inputs['items']);

        return $this->sendResponse(
            ['updated' => $updated],
            'تم تحديث الأسعار بنجاح'
        );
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

    /**
     * حركة المنتج (§2.11). التاريخان اختياريان — بدونهما تُعرض كل الفترة.
     */
    public function getProductMovements(array $inputs, Product $product)
    {
        // تحقق صريح من ملكية المنتج إضافةً إلى الـ global scope
        if ((int) $product->store_id !== (int) JWTAuth::user()->id) {
            return $this->sendError('المنتج غير موجود', 404);
        }

        $created_at_from = !empty($inputs['created_at_from'])
            ? Carbon::parse($inputs['created_at_from'])->format('Y-m-d H:i:s')
            : null;

        $created_at_to = !empty($inputs['created_at_to'])
            ? $this->endOfPeriod($inputs['created_at_to'])
            : null;

        $data = $this->productMovementRepository->getProductMovements(
            $product,
            $created_at_from,
            $created_at_to
        );

        return $this->sendResponse(
            $data,
            'تم الحصول على حركة المنتج بنجاح'
        );
    }

    /**
     * تاريخ نهاية الفترة: إذا وصل بلا وقت (منتصف الليل) يُعتبر نهاية اليوم
     * حتى لا تُستبعد حركات اليوم الأخير عند اختيار فترة من منتقي التواريخ.
     */
    private function endOfPeriod(string $dateTime): string
    {
        $date = Carbon::parse($dateTime);
        if ($date->format('H:i:s') === '00:00:00') {
            $date = $date->endOfDay();
        }
        return $date->format('Y-m-d H:i:s');
    }
}
