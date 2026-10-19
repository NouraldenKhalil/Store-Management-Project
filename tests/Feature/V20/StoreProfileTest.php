<?php

namespace Tests\Feature\V20;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\V13\V13TestCase;

/**
 * هوية المحل والرصيد على المستندات (§1 و§2 و§3 و§4 من مواصفات 2.0).
 */
class StoreProfileTest extends V13TestCase
{
    /* ------------------------------ الهوية ------------------------------ */

    public function test_the_profile_is_saved_and_read_back(): void
    {
        $store = $this->createStore('متجر');

        $this->asStore($store)->postJson('/api/account/profile', [
            'business_name' => 'دهانات الصباغ والنعيمي',
            'business_phone' => '0999111222',
            'business_address' => 'حلب — الجميلية',
        ])->assertOk();

        $this->asStore($store)->getJson('/api/account/profile')
            ->assertOk()
            ->assertJsonPath('data.business_name', 'دهانات الصباغ والنعيمي')
            ->assertJsonPath('data.business_phone', '0999111222')
            ->assertJsonPath('data.business_address', 'حلب — الجميلية');
    }

    public function test_every_field_is_optional(): void
    {
        $store = $this->createStore('متجر');

        $this->asStore($store)->postJson('/api/account/profile', [])->assertOk();

        $this->asStore($store)->getJson('/api/account/profile')
            ->assertOk()
            ->assertJsonPath('data.business_name', null);
    }

    /** الاسم التجاري الفارغ يرتدّ إلى اسم الحساب فلا تُطبع فاتورة بلا اسم. */
    public function test_the_account_name_is_returned_as_a_fallback(): void
    {
        $store = $this->createStore('متجر');

        $this->asStore($store)->getJson('/api/account/profile')
            ->assertOk()
            ->assertJsonPath('data.name', $store->name)
            ->assertJsonPath('data.business_name', null);
    }

    public function test_an_empty_value_clears_a_saved_field(): void
    {
        $store = $this->createStore('متجر');

        $this->asStore($store)->postJson('/api/account/profile', [
            'business_phone' => '0999111222',
        ])->assertOk();

        $this->asStore($store)->postJson('/api/account/profile', [
            'business_phone' => '',
        ])->assertOk()->assertJsonPath('data.business_phone', null);
    }

    public function test_the_logo_is_stored(): void
    {
        Storage::fake('public');
        $store = $this->createStore('متجر');

        $this->asStore($store)->post('/api/account/profile', [
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertOk();

        $logo = DB::table('stores')->where('id', $store->id)->value('logo');
        $this->assertNotNull($logo);
    }

    /** كل متجر يقرأ هويته هو — التوكن يحدّد المتجر، لا معرّف في المسار. */
    public function test_each_store_reads_only_its_own_profile(): void
    {
        $store = $this->createStore('متجر أول');
        $other = $this->createStore('متجر ثانٍ');

        $this->asStore($other)->postJson('/api/account/profile', [
            'business_name' => 'محل آخر',
        ])->assertOk();

        $this->asStore($store)->getJson('/api/account/profile')
            ->assertOk()
            ->assertJsonPath('data.business_name', null);
    }

    /* ------------------------------ الرصيد ------------------------------ */

    public function test_the_bill_carries_the_balance_before_and_after(): void
    {
        $store = $this->createStore('متجر');
        $contact = $this->createContact($store, 'زبون');
        $product = $this->createProduct($store, ['quantity' => 100, 'price' => 50]);

        $billId = $this->createBillViaApi($store, 'زبون خاص', $contact->id, [
            ['product_id' => $product->id, 'quantity' => 4, 'price' => 50],
        ]);

        $bill = $this->asStore($store)->getJson("/api/bill/$billId")->assertOk();

        $before = (float) $bill->json('data.bill.balance_before');
        $after = (float) $bill->json('data.bill.balance_after');

        // فاتورة زبون بـ200: الرصيد ينقص 200 (صار عليه).
        $this->assertEqualsWithDelta(0.0, $before, 0.001);
        $this->assertEqualsWithDelta(-200.0, $after, 0.001);
    }

    public function test_the_balance_after_matches_the_stored_contact_balance(): void
    {
        $store = $this->createStore('متجر');
        $contact = $this->createContact($store, 'زبون');
        $product = $this->createProduct($store, ['quantity' => 100, 'price' => 50]);

        $billId = $this->createBillViaApi($store, 'زبون خاص', $contact->id, [
            ['product_id' => $product->id, 'quantity' => 3, 'price' => 50],
        ]);

        $stored = (float) DB::table('contacts')->where('id', $contact->id)->value('debts_value');
        $after = (float) $this->asStore($store)->getJson("/api/bill/$billId")
            ->assertOk()->json('data.bill.balance_after');

        $this->assertEqualsWithDelta($stored, $after, 0.001);
    }

    public function test_a_bill_without_a_contact_has_no_balances(): void
    {
        $store = $this->createStore('متجر');
        $product = $this->createProduct($store, ['quantity' => 100, 'price' => 50]);

        $billId = $this->createBillViaApi($store, 'زبون عام', null, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 50],
        ]);

        $bill = $this->asStore($store)->getJson("/api/bill/$billId")->assertOk();

        $this->assertNull($bill->json('data.bill.balance_before'));
        $this->assertNull($bill->json('data.bill.balance_after'));
    }

    public function test_the_payment_carries_the_balance_before_and_after(): void
    {
        $store = $this->createStore('متجر');
        $contact = $this->createContact($store, 'زبون');

        $this->asStore($store)->postJson('/api/payment/store', [
            'contact_id' => $contact->id,
            'value' => 150,
            'direction' => 'قبض',
            'created_at' => now()->format('Y-m-d H:i:s'),
        ])->assertSuccessful();

        $payments = $this->asStore($store)
            ->getJson('/api/payment?contact_id=' . $contact->id)
            ->assertOk()
            ->json('data.payments');

        $this->assertNotEmpty($payments);
        $payment = $payments[0];

        // قبض 150: الرصيد يزيد 150 (نقص ما عليه).
        $this->assertEqualsWithDelta(0.0, (float) $payment['balance_before'], 0.001);
        $this->assertEqualsWithDelta(150.0, (float) $payment['balance_after'], 0.001);
    }
}
