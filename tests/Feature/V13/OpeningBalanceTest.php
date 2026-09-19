<?php

namespace Tests\Feature\V13;

use Illuminate\Support\Facades\DB;

/**
 * §2.8 · §2.9 · §3.7 — قيود الرصيد السابق.
 */
class OpeningBalanceTest extends V13TestCase
{
    public function test_store_and_destroy_apply_and_reverse_the_balance(): void
    {
        $store = $this->createStore();
        $customer = $this->createContact($store, 'زبون', ['debts_value' => -40]);

        $this->asStore($store)->postJson('/api/opening-balance/store', [
            'contact_id' => $customer->id,
            'value' => -500,
            'note' => 'دين قديم',
            'created_at' => '2026-01-01 09:00:00',
        ])->assertStatus(201)->assertJson(['success' => true, 'message' => 'تم إضافة الرصيد السابق']);

        // debts_value += value (موقّعة: سالب = عليه)
        $this->assertMoney(-540, $this->balance($customer->id));
        $entry = DB::table('opening_balances')->first();
        $this->assertSame($customer->id, (int) $entry->contact_id);
        $this->assertSame($store->id, (int) $entry->store_id);
        $this->assertMoney(-500, $entry->value);
        $this->assertSame('دين قديم', $entry->note);
        $this->assertSame('2026-01-01 09:00:00', (string) $entry->created_at);

        $index = $this->asStore($store)->getJson("/api/opening-balance?contact_id={$customer->id}")->assertOk();
        $this->assertCount(1, $index->json('data.opening_balances'));
        $this->assertSame([
            'id' => $entry->id,
            'contact_id' => $customer->id,
            'note' => 'دين قديم',
            'created_at' => '2026-01-01 09:00:00',
        ], array_diff_key($index->json('data.opening_balances.0'), ['value' => true]));
        $this->assertMoney(-500, $index->json('data.opening_balances.0.value'));

        $this->asStore($store)->deleteJson("/api/opening-balance/{$entry->id}")
            ->assertOk()
            ->assertJson(['success' => true, 'message' => 'تم حذف الرصيد السابق']);

        $this->assertMoney(-40, $this->balance($customer->id));
        $this->assertSame(0, DB::table('opening_balances')->count());
    }

    public function test_positive_value_for_supplier_means_i_owe_him(): void
    {
        $store = $this->createStore();
        $supplier = $this->createContact($store, 'مورد');

        $this->asStore($store)->postJson('/api/opening-balance/store', [
            'contact_id' => $supplier->id,
            'value' => 250.5,
            'created_at' => '2026-01-01 09:00:00',
        ])->assertStatus(201);

        $this->assertMoney(250.5, $this->balance($supplier->id));
    }

    public function test_zero_value_is_rejected(): void
    {
        $store = $this->createStore();
        $customer = $this->createContact($store, 'زبون');

        foreach ([0, '0.0', '-0'] as $value) {
            $response = $this->asStore($store)->postJson('/api/opening-balance/store', [
                'contact_id' => $customer->id,
                'value' => $value,
                'created_at' => '2026-01-01 09:00:00',
            ]);
            $this->assertApiError($response, 422);
        }

        $this->assertSame(0, DB::table('opening_balances')->count());
        $this->assertMoney(0, $this->balance($customer->id));
    }

    public function test_contact_details_include_opening_balances_and_returns_without_legacy_field(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 9]);
        $customer = $this->createContact($store, 'زبون');

        $this->asStore($store)->postJson('/api/opening-balance/store', [
            'contact_id' => $customer->id,
            'value' => -300,
            'note' => 'رصيد أول',
            'created_at' => '2026-01-01 09:00:00',
        ])->assertStatus(201);
        $this->asStore($store)->postJson('/api/opening-balance/store', [
            'contact_id' => $customer->id,
            'value' => 100,
            'created_at' => '2026-02-01 09:00:00',
        ])->assertStatus(201);
        $returnId = $this->createReturnViaApi($store, $customer->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 30],
        ]);

        $response = $this->asStore($store)->getJson("/api/contact/{$customer->id}")->assertOk();

        $response->assertJsonMissingPath('data.contact.opening_balance')
            ->assertJsonPath('data.contact.id', $customer->id)
            ->assertJsonStructure([
                'data' => [
                    'contact',
                    'bills',
                    'payments',
                    'opening_balances' => [['id', 'contact_id', 'value', 'note', 'created_at']],
                    'returns' => [['id', 'bill_id', 'contact_id', 'contact', 'total_value', 'refund_method', 'note', 'created_at', 'items']],
                ],
            ]);
        $this->assertMoney(-140, $response->json('data.contact.debts_value'));   // −300 + 100 + 60

        $entries = $response->json('data.opening_balances');
        $this->assertCount(2, $entries);
        // الأحدث أولاً
        $this->assertMoney(100, $entries[0]['value']);
        $this->assertMoney(-300, $entries[1]['value']);
        $this->assertSame('رصيد أول', $entries[1]['note']);

        $returns = $response->json('data.returns');
        $this->assertCount(1, $returns);
        $this->assertSame($returnId, $returns[0]['id']);
        $this->assertMoney(60, $returns[0]['total_value']);
        $this->assertSame($product->id, $returns[0]['items'][0]['product_id']);
    }

    public function test_contact_details_bills_carry_paid_flag_and_discount_lines(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);
        $customer = $this->createContact($store, 'زبون');

        $paidId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 10],
        ], paid: 1, createdAt: '2026-09-01 10:00:00');
        $unpaidId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 10, 'discount' => 5],
        ], createdAt: '2026-09-02 10:00:00');

        $response = $this->asStore($store)->getJson("/api/contact/{$customer->id}")->assertOk();
        $bills = collect($response->json('data.bills'))->keyBy('id');

        $this->assertTrue($bills[$paidId]['paid']);
        $this->assertFalse($bills[$unpaidId]['paid']);
        $this->assertMoney(15, $bills[$unpaidId]['total_value']);
        $this->assertCount(1, $response->json('data.payments'));
        $this->assertMoney(-15, $response->json('data.contact.debts_value'));
        $this->assertSame([], $response->json('data.opening_balances'));
        $this->assertSame([], $response->json('data.returns'));
    }

    public function test_legacy_opening_balance_on_contact_create_becomes_an_entry(): void
    {
        $store = $this->createStore();

        $this->asStore($store)->postJson('/api/contact/store', [
            'name' => 'زبون قديم',
            'address' => 'حلب',
            'phone_number' => '0933111222',
            'type' => 'زبون',
            'opening_balance' => -500,
        ])->assertStatus(201);

        $contact = DB::table('contacts')->where('store_id', $store->id)->where('name', 'زبون قديم')->first();
        $this->assertNotNull($contact);
        $this->assertMoney(-500, $contact->debts_value);

        $entries = DB::table('opening_balances')->where('contact_id', $contact->id)->get();
        $this->assertCount(1, $entries);
        $this->assertMoney(-500, $entries[0]->value);
        $this->assertSame('رصيد سابق', $entries[0]->note);
        $this->assertSame($store->id, (int) $entries[0]->store_id);

        // حذف القيد يعيد الرصيد إلى الصفر (جهة الاتصال الجديدة تبدأ بـ 0)
        $this->asStore($store)->deleteJson("/api/opening-balance/{$entries[0]->id}")->assertOk();
        $this->assertMoney(0, $this->balance($contact->id));
    }

    public function test_contact_create_without_opening_balance_starts_at_zero_with_no_entry(): void
    {
        $store = $this->createStore();

        $this->asStore($store)->postJson('/api/contact/store', [
            'name' => 'زبون جديد',
            'address' => 'حمص',
            'phone_number' => '0933444555',
            'type' => 'زبون',
            'opening_balance' => 0,
        ])->assertStatus(201);

        $contact = DB::table('contacts')->where('name', 'زبون جديد')->first();
        $this->assertMoney(0, $contact->debts_value);
        $this->assertSame(0, DB::table('opening_balances')->count());
    }
}
