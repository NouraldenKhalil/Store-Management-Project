<?php

namespace Tests\Feature\V14;

use App\Models\Category;
use App\Models\Store;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\V13\V13TestCase;

/**
 * أساس اختبارات 1.4.0 — يبني على أدوات 1.3 (متاجر وتوكنات حقيقية على قاعدة MySQL منفصلة)
 * ويضيف ما تحتاجه ميزات 1.4: إنشاء المنتج عبر الـ API (حتى يمرّ الباركود بالتحقق)
 * وقراءة الباركود من القاعدة مباشرة.
 */
abstract class V14TestCase extends V13TestCase
{
    /** @var array<int, array{category_id:int, unit_id:int}> تصنيف ووحدة جاهزان لكل متجر */
    private array $catalog = [];

    private int $v14Seq = 0;

    /* ------------------------------ المنتج عبر الـ API ------------------------------ */

    /**
     * حمولة POST /api/product/store كاملة، مع تصنيف ووحدة يخصّان المتجر.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected function productPayload(Store $store, array $overrides = []): array
    {
        $catalog = $this->catalogFor($store);
        $this->v14Seq++;

        return array_merge([
            'name' => 'منتج واجهة ' . $store->id . '-' . $this->v14Seq,
            'price' => 100,
            'quantity' => 5,
            'category_id' => $catalog['category_id'],
            'unit_id' => $catalog['unit_id'],
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    protected function postProduct(Store $store, array $overrides = []): TestResponse
    {
        return $this->asStore($store)->postJson('/api/product/store', $this->productPayload($store, $overrides));
    }

    /**
     * إنشاء منتج عبر الـ API وإرجاع معرّفه (يفشل الاختبار إن لم يُنشأ).
     *
     * @param array<string, mixed> $overrides
     */
    protected function createProductViaApi(Store $store, array $overrides = []): int
    {
        $payload = $this->productPayload($store, $overrides);

        $this->asStore($store)->postJson('/api/product/store', $payload)->assertStatus(201);

        return (int) DB::table('products')
            ->where('store_id', $store->id)
            ->where('name', $payload['name'])
            ->value('id');
    }

    /* ------------------------------ القراءة للتحقق ------------------------------ */

    protected function barcode(int $productId): ?string
    {
        $value = DB::table('products')->where('id', $productId)->value('barcode');

        return $value === null ? null : (string) $value;
    }

    /**
     * @return array{category_id:int, unit_id:int}
     */
    private function catalogFor(Store $store): array
    {
        if (!isset($this->catalog[$store->id])) {
            $category = Category::create(['name' => 'تصنيف الواجهة', 'store_id' => $store->id]);
            $unit = Unit::create(['name' => 'وحدة الواجهة', 'symbol' => 'وح', 'store_id' => $store->id]);

            $this->catalog[$store->id] = [
                'category_id' => (int) $category->id,
                'unit_id' => (int) $unit->id,
            ];
        }

        return $this->catalog[$store->id];
    }
}
