<?php

namespace Tests\Feature\V15;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * §1.1 — تعديل الأسعار بالجملة عبر POST /product/bulk-prices.
 *
 * الحالات السبع من §8: تحديث دفعة واحدة · الحقل المُرسل وحده يُكتب · منتج متجر
 * آخر مرفوض · عنصر بلا سعر مرفوض · المعرّف المكرر مرفوض · السعر السالب يُسقط
 * الطلب كله (ذرّية المعاملة) · المسار لا يلتقطه مسار تعديل المنتج.
 */
class BulkPricesTest extends V15TestCase
{
    private const SUCCESS_MESSAGE = 'تم تحديث الأسعار بنجاح';
    private const NO_PRICE_MESSAGE = 'لا يوجد سعر لتحديثه';
    private const DUPLICATE_MESSAGE = 'المنتج مكرر في الطلب';

    /** الحالة 1 — تحديث أسعار مبيع لعدة منتجات دفعة واحدة */
    public function test_sale_prices_of_many_products_are_updated_in_one_request(): void
    {
        $store = $this->createStore();
        $first = $this->createProduct($store, ['price' => 100, 'cost_price' => 40]);
        $second = $this->createProduct($store, ['price' => 200, 'cost_price' => 80]);
        $third = $this->createProduct($store, ['price' => 300, 'cost_price' => 120]);

        $this->bulkPrices($store, [
            ['id' => $first->id, 'price' => 150],
            ['id' => $second->id, 'price' => 0],
            ['id' => $third->id, 'price' => 99.75],
        ])->assertOk()->assertJson([
            'success' => true,
            'message' => self::SUCCESS_MESSAGE,
            'data' => ['updated' => 3],
        ]);

        $this->assertMoney(150, $this->price($first->id));
        $this->assertMoney(0, $this->price($second->id));
        $this->assertMoney(99.75, $this->price($third->id));

        // رأس المال لم يُرسل فلم يُمسّ في أي منها
        $this->assertMoney(40, $this->costPrice($first->id));
        $this->assertMoney(80, $this->costPrice($second->id));
        $this->assertMoney(120, $this->costPrice($third->id));
    }

    /** الحالة 2 — إرسال price وحده لا يمسّ cost_price والعكس */
    public function test_only_the_field_that_was_sent_is_written(): void
    {
        $store = $this->createStore();
        $saleOnly = $this->createProduct($store, ['price' => 100, 'cost_price' => 40]);
        $costOnly = $this->createProduct($store, ['price' => 200, 'cost_price' => 80]);
        $both = $this->createProduct($store, ['price' => 300, 'cost_price' => 120]);

        $this->bulkPrices($store, [
            ['id' => $saleOnly->id, 'price' => 175],
            ['id' => $costOnly->id, 'cost_price' => 95],
            ['id' => $both->id, 'price' => 350, 'cost_price' => 130],
        ])->assertOk()->assertJson(['data' => ['updated' => 3]]);

        // سعر المبيع وحده: رأس المال كما كان
        $this->assertMoney(175, $this->price($saleOnly->id));
        $this->assertMoney(40, $this->costPrice($saleOnly->id));

        // رأس المال وحده: سعر المبيع كما كان (ولم يُصفَّر بـ null)
        $this->assertMoney(200, $this->price($costOnly->id));
        $this->assertMoney(95, $this->costPrice($costOnly->id));

        // الاثنان معاً
        $this->assertMoney(350, $this->price($both->id));
        $this->assertMoney(130, $this->costPrice($both->id));

        // null صريح = بلا تغيير أيضاً: لا يُكتب فوق عمود غير قابل لـ null
        $this->bulkPrices($store, [
            ['id' => $both->id, 'price' => 400, 'cost_price' => null],
        ])->assertOk()->assertJson(['data' => ['updated' => 1]]);

        $this->assertMoney(400, $this->price($both->id));
        $this->assertMoney(130, $this->costPrice($both->id));
    }

    /** الحالة 3 — منتج من متجر آخر ← 422 ولا يُكتب شيء */
    public function test_a_product_of_another_store_is_rejected(): void
    {
        $storeA = $this->createStore();
        $storeB = $this->createStore();
        $mine = $this->createProduct($storeA, ['price' => 100, 'cost_price' => 40]);
        $theirs = $this->createProduct($storeB, ['price' => 500, 'cost_price' => 300]);

        $this->assertApiError(
            $this->bulkPrices($storeA, [
                ['id' => $mine->id, 'price' => 111],
                ['id' => $theirs->id, 'price' => 1],
            ]),
            422
        );

        $this->assertMoney(100, $this->price($mine->id));
        $this->assertMoney(500, $this->price($theirs->id));
        $this->assertMoney(300, $this->costPrice($theirs->id));

        // والمنتج المحذوف ناعماً مرفوض كذلك (withoutTrashed)
        $trashed = $this->createProduct($storeA, ['price' => 60]);
        $this->asStore($storeA)->deleteJson("/api/product/{$trashed->id}")->assertOk();

        $this->assertApiError($this->bulkPrices($storeA, [['id' => $trashed->id, 'price' => 7]]), 422);
        $this->assertMoney(60, $this->price($trashed->id));
    }

    /** الحالة 4 — عنصر بلا أي سعر ← 422 لا يوجد سعر لتحديثه */
    public function test_an_item_without_any_price_is_rejected(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['price' => 100, 'cost_price' => 40]);
        $other = $this->createProduct($store, ['price' => 200, 'cost_price' => 80]);

        $this->assertApiError(
            $this->bulkPrices($store, [
                ['id' => $other->id, 'price' => 222],
                ['id' => $product->id],
            ]),
            422,
            self::NO_PRICE_MESSAGE
        );

        // لا شيء من الطلب كُتب
        $this->assertMoney(200, $this->price($other->id));
        $this->assertMoney(100, $this->price($product->id));

        // القيمتان null معاً = بلا سعر أيضاً
        $this->assertApiError(
            $this->bulkPrices($store, [['id' => $product->id, 'price' => null, 'cost_price' => null]]),
            422,
            self::NO_PRICE_MESSAGE
        );
        $this->assertMoney(100, $this->price($product->id));
        $this->assertMoney(40, $this->costPrice($product->id));
    }

    /** الحالة 5 — معرّف مكرر في نفس الطلب ← 422 المنتج مكرر في الطلب */
    public function test_a_duplicated_id_in_the_same_payload_is_rejected(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['price' => 100, 'cost_price' => 40]);
        $other = $this->createProduct($store, ['price' => 200, 'cost_price' => 80]);

        $this->assertApiError(
            $this->bulkPrices($store, [
                ['id' => $product->id, 'price' => 111],
                ['id' => $other->id, 'price' => 222],
                ['id' => $product->id, 'cost_price' => 55],
            ]),
            422,
            self::DUPLICATE_MESSAGE
        );

        $this->assertMoney(100, $this->price($product->id));
        $this->assertMoney(40, $this->costPrice($product->id));
        $this->assertMoney(200, $this->price($other->id));
    }

    /** الحالة 6 — سعر سالب ← 422، ولا يُحفظ أي شيء من الطلب (ذرّية المعاملة) */
    public function test_a_negative_price_rejects_the_whole_request_and_writes_nothing(): void
    {
        $store = $this->createStore();
        $good = $this->createProduct($store, ['price' => 100, 'cost_price' => 40]);
        $bad = $this->createProduct($store, ['price' => 200, 'cost_price' => 80]);

        $this->assertApiError(
            $this->bulkPrices($store, [
                ['id' => $good->id, 'price' => 150],
                ['id' => $bad->id, 'price' => -1],
            ]),
            422,
            'يجب أن تكون قيمة سعر المبيع أكبر من أو تساوي 0.'
        );

        // السطر السليم الذي سبق السطر الفاسد لم يُكتب
        $this->assertMoney(100, $this->price($good->id));
        $this->assertMoney(200, $this->price($bad->id));

        // ورأس المال السالب كذلك
        $this->assertApiError(
            $this->bulkPrices($store, [
                ['id' => $good->id, 'cost_price' => 45],
                ['id' => $bad->id, 'cost_price' => -0.5],
            ]),
            422
        );

        $this->assertMoney(40, $this->costPrice($good->id));
        $this->assertMoney(80, $this->costPrice($bad->id));
    }

    /** الحالة 7 — POST /product/bulk-prices لا يُلتقط بمسار POST /product/{product} */
    public function test_the_bulk_prices_route_is_not_swallowed_by_the_product_update_route(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['price' => 100, 'cost_price' => 40]);

        // المسار نفسه مربوط بـ bulkPrices لا بـ update
        $this->assertSame(
            'bulkPrices',
            Route::getRoutes()
                ->match(Request::create('/api/product/bulk-prices', 'POST'))
                ->getActionMethod()
        );

        // وبحمولة فارغة يردّ تحقُّق bulk-prices (422) لا 404 ربط النموذج على {product}
        $this->assertApiError($this->postBulkPrices($store, []), 422, 'حقل المنتجات مطلوب.');

        // وبحمولة صحيحة يصل الطلب فعلاً
        $this->bulkPrices($store, [['id' => $product->id, 'price' => 123]])
            ->assertOk()
            ->assertJson(['message' => self::SUCCESS_MESSAGE, 'data' => ['updated' => 1]]);
        $this->assertMoney(123, $this->price($product->id));

        // ومسار تعديل المنتج الاعتيادي ما يزال يعمل
        $this->asStore($store)->postJson("/api/product/{$product->id}", ['price' => 321])
            ->assertStatus(201);
        $this->assertMoney(321, $this->price($product->id));
    }

    /**
     * §1.1 (البند الأخير) — التعديل اليدوي لا يُلغى بـ refreshCostFromLastPurchase:
     * رأس المال المُدخَل بالجملة يبقى كما أدخله المستخدم رغم وجود فاتورة شراء.
     */
    public function test_a_manual_cost_is_not_overwritten_from_the_last_purchase(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');

        // فاتورة مورد تضبط التكلفة على صافي سعر الوحدة = (4×25 − 10) / 4 = 22.5
        $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 4, 'price' => 25, 'discount' => 10],
        ]);
        $this->assertMoney(22.5, $this->costPrice($product->id));

        $this->bulkPrices($store, [['id' => $product->id, 'cost_price' => 33.5]])
            ->assertOk()
            ->assertJson(['data' => ['updated' => 1]]);

        $this->assertMoney(33.5, $this->costPrice($product->id));
        // ولا سطر شراء جديد أُنشئ
        $this->assertSame(1, DB::table('bill_items')->where('product_id', $product->id)->count());
    }
}
