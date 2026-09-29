<?php

namespace Tests\Feature\V15;

use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\V14\V14TestCase;

/**
 * أساس اختبارات 1.5.0 — يبني على أدوات 1.3 و1.4 (متاجر وتوكنات حقيقية على قاعدة
 * MySQL منفصلة، والعملية المختبَرة تمرّ دائماً عبر الـ API) ويضيف ما يحتاجه
 * تعديل الأسعار بالجملة (§1.1): إرسال الطلب وقراءة سعر المبيع من القاعدة.
 */
abstract class V15TestCase extends V14TestCase
{
    /* ------------------------------ الطلب ------------------------------ */

    /**
     * POST /api/product/bulk-prices بحمولة `items` جاهزة.
     *
     * @param array<int, array<string, mixed>> $items
     */
    protected function bulkPrices(Store $store, array $items): TestResponse
    {
        return $this->postBulkPrices($store, ['items' => $items]);
    }

    /**
     * نفس المسار بحمولة خام (للحالات التي يكون فيها `items` نفسه محلّ الاختبار).
     *
     * @param array<string, mixed> $payload
     */
    protected function postBulkPrices(Store $store, array $payload): TestResponse
    {
        return $this->asStore($store)->postJson('/api/product/bulk-prices', $payload);
    }

    /* ------------------------------ القراءة للتحقق ------------------------------ */

    protected function price(int $productId): float
    {
        return (float) DB::table('products')->where('id', $productId)->value('price');
    }
}
