<?php

namespace Tests\Feature\V19;

use Illuminate\Support\Facades\DB;
use Tests\Feature\V13\V13TestCase;

/**
 * كشف حساب جهة الاتصال ودفع الفاتورة (§6 و§8 و§9 من مواصفات 1.9).
 */
class ContactStatementTest extends V13TestCase
{
    private function statement($store, int $contactId, array $query = [])
    {
        return $this->asStore($store)
            ->getJson("/api/contact/$contactId/statement?" . http_build_query($query));
    }

    /* ------------------------------ الكشف ------------------------------ */

    /**
     * الحارس الأهم: الكشف يعيد بناء الحركات من مصادرها، بينما
     * `contacts.debts_value` مجموع جارٍ مخزَّن. لو اختلفت الإشارات بينهما
     * لأعطى الكشف رصيداً لا يطابق ما يراه المستخدم في صفحة الزبون.
     */
    public function test_the_running_balance_matches_the_stored_contact_balance(): void
    {
        $store = $this->createStore('متجر');
        $contact = $this->createContact($store, 'زبون');
        $product = $this->createProduct($store, ['quantity' => 100, 'price' => 50]);

        $this->createBillViaApi($store, 'زبون خاص', $contact->id, [
            ['product_id' => $product->id, 'quantity' => 4, 'price' => 50],
        ]);

        $this->asStore($store)->postJson('/api/payment/store', [
            'contact_id' => $contact->id,
            'value' => 120,
            'direction' => 'قبض',
            'created_at' => now()->format('Y-m-d H:i:s'),
        ])->assertSuccessful();

        $stored = (float) DB::table('contacts')->where('id', $contact->id)->value('debts_value');

        $this->assertEqualsWithDelta(
            $stored,
            $this->statement($store, $contact->id)->assertOk()->json('data.closing_balance'),
            0.001
        );
    }

    public function test_the_statement_can_show_payments_only(): void
    {
        $store = $this->createStore('متجر');
        $contact = $this->createContact($store, 'زبون');
        $product = $this->createProduct($store, ['quantity' => 100, 'price' => 50]);

        $this->createBillViaApi($store, 'زبون خاص', $contact->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 50],
        ]);
        $this->asStore($store)->postJson('/api/payment/store', [
            'contact_id' => $contact->id,
            'value' => 70,
            'direction' => 'قبض',
            'created_at' => now()->format('Y-m-d H:i:s'),
        ])->assertSuccessful();

        $kinds = array_column(
            $this->statement($store, $contact->id, ['type' => 'payments'])
                ->assertOk()->json('data.entries'),
            'kind'
        );

        $this->assertSame(['دفعة'], array_values(array_unique($kinds)));
    }

    public function test_entries_before_the_range_become_the_opening_balance(): void
    {
        $store = $this->createStore('متجر');
        $contact = $this->createContact($store, 'زبون');

        DB::table('opening_balances')->insert([
            'contact_id' => $contact->id,
            'value' => 800,
            'note' => 'رصيد سابق',
            'created_at' => now()->subDays(10)->format('Y-m-d H:i:s'),
            'updated_at' => now()->subDays(10)->format('Y-m-d H:i:s'),
            'store_id' => $store->id,
        ]);

        $response = $this->statement($store, $contact->id, [
            'created_at_from' => now()->subDay()->format('Y-m-d'),
            'created_at_to' => now()->format('Y-m-d'),
        ])->assertOk();

        $this->assertEqualsWithDelta(800.0, $response->json('data.opening_balance'), 0.001);
        $this->assertSame([], $response->json('data.entries'));
        $this->assertEqualsWithDelta(800.0, $response->json('data.closing_balance'), 0.001);
    }

    public function test_a_contact_of_another_store_is_not_reachable(): void
    {
        $store = $this->createStore('متجر أول');
        $other = $this->createStore('متجر ثانٍ');
        $foreign = $this->createContact($other, 'زبون');

        $this->statement($store, $foreign->id)->assertStatus(404);
    }

    /* ------------------------------ دفع الفاتورة ------------------------------ */

    public function test_a_payment_linked_to_a_bill_lowers_its_remaining_value(): void
    {
        $store = $this->createStore('متجر');
        $contact = $this->createContact($store, 'زبون');
        $product = $this->createProduct($store, ['quantity' => 100, 'price' => 50]);

        $billId = $this->createBillViaApi($store, 'زبون خاص', $contact->id, [
            ['product_id' => $product->id, 'quantity' => 4, 'price' => 50],
        ]);

        $before = $this->asStore($store)->getJson("/api/bill/$billId")->assertOk();
        $this->assertEqualsWithDelta(200.0, $before->json('data.bill.remaining_value'), 0.001);

        $this->asStore($store)->postJson('/api/payment/store', [
            'contact_id' => $contact->id,
            'bill_id' => $billId,
            'value' => 120,
            'direction' => 'قبض',
            'created_at' => now()->format('Y-m-d H:i:s'),
        ])->assertSuccessful();

        $after = $this->asStore($store)->getJson("/api/bill/$billId")->assertOk();
        $this->assertEqualsWithDelta(120.0, $after->json('data.bill.paid_value'), 0.001);
        $this->assertEqualsWithDelta(80.0, $after->json('data.bill.remaining_value'), 0.001);
    }

    public function test_a_bill_of_another_store_cannot_be_paid(): void
    {
        $store = $this->createStore('متجر أول');
        $other = $this->createStore('متجر ثانٍ');

        $contact = $this->createContact($store, 'زبون');
        $foreignContact = $this->createContact($other, 'زبون');
        $foreignProduct = $this->createProduct($other, ['quantity' => 10, 'price' => 20]);

        $foreignBill = $this->createBillViaApi($other, 'زبون خاص', $foreignContact->id, [
            ['product_id' => $foreignProduct->id, 'quantity' => 1, 'price' => 20],
        ]);

        $this->asStore($store)->postJson('/api/payment/store', [
            'contact_id' => $contact->id,
            'bill_id' => $foreignBill,
            'value' => 10,
            'direction' => 'قبض',
            'created_at' => now()->format('Y-m-d H:i:s'),
        ])->assertStatus(422);
    }
}
