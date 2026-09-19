<?php

namespace Tests\Feature\V13;

use Illuminate\Support\Facades\DB;

/**
 * عزل المتاجر داخل عملية واحدة تخدم عدة طلبات (Octane / worker) — بلا أي تصفير لحالة JWT
 * بين الطلبات. يثبت أن VerifyJwtToken يعمل قبل ربط نماذج المسار (bootstrap/app.php)،
 * فلا يُربط {bill} بمتجر الطلب السابق.
 */
class SameProcessIsolationTest extends V13TestCase
{
    protected function resetTenantState(): void
    {
        // عمداً بلا تصفير: المتجر المحفوظ من الطلب السابق يبقى في الذاكرة
    }

    public function test_route_binding_uses_the_current_request_store_not_the_previous_one(): void
    {
        $a = $this->createStore();
        $b = $this->createStore();
        $productA = $this->createProduct($a, ['quantity' => 10]);
        $customerA = $this->createContact($a, 'زبون');

        $billA = $this->createBillViaApi($a, 'زبون خاص', $customerA->id, [
            ['product_id' => $productA->id, 'quantity' => 1, 'price' => 10],
        ]);

        $this->asStore($a)->getJson("/api/bill/{$billA}")->assertOk();
        $this->asStore($b)->getJson("/api/bill/{$billA}")->assertStatus(404);
        $this->asStore($a)->getJson("/api/bill/{$billA}")->assertOk();
        $this->asStore($b)->getJson("/api/contact/{$customerA->id}")->assertStatus(404);
        $this->asStore($b)->deleteJson("/api/bill/{$billA}", ['money_recovery' => 1])->assertStatus(404);

        $this->assertNotNull($this->bill($billA));
        $this->assertSame(9, (int) DB::table('products')->where('id', $productA->id)->value('quantity'));
    }
}
