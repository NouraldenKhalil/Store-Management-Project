<?php

namespace Tests\Feature\V13;

use App\Models\Contact;
use Illuminate\Support\Facades\DB;

/**
 * حذف الدفعات: عكس الرصيد حسب الاتجاه، وعدم الانهيار حين تكون جهة الاتصال
 * محذوفة ناعماً (كان ContactRepository::find يرمي TypeError → 500).
 */
class PaymentDeleteTest extends V13TestCase
{
    private function storePayment($store, Contact $contact, float $value, string $direction): int
    {
        $this->asStore($store)->postJson('/api/payment/store', [
            'contact_id' => $contact->id,
            'value' => $value,
            'direction' => $direction,
            'created_at' => now()->format('Y-m-d H:i:s'),
        ])->assertStatus(201);

        return (int) DB::table('payments')->where('contact_id', $contact->id)->max('id');
    }

    private function debts(Contact $contact): float
    {
        return (float) DB::table('contacts')->where('id', $contact->id)->value('debts_value');
    }

    public function test_deleting_inbound_payment_with_recovery_reverses_the_balance(): void
    {
        $store = $this->createStore();
        $customer = $this->createContact($store, 'زبون', ['debts_value' => -500]);

        $id = $this->storePayment($store, $customer, 200, 'قبض');
        $this->assertEqualsWithDelta(-300, $this->debts($customer), 0.001);

        $this->asStore($store)->deleteJson("/api/payment/{$id}?money_recovery=1")->assertOk();

        $this->assertEqualsWithDelta(-500, $this->debts($customer), 0.001);
        $this->assertDatabaseMissing('payments', ['id' => $id]);
    }

    public function test_deleting_outbound_payment_with_recovery_reverses_the_balance(): void
    {
        $store = $this->createStore();
        $supplier = $this->createContact($store, 'مورد', ['debts_value' => 800]);

        $id = $this->storePayment($store, $supplier, 300, 'دفع');
        $this->assertEqualsWithDelta(500, $this->debts($supplier), 0.001);

        $this->asStore($store)->deleteJson("/api/payment/{$id}?money_recovery=1")->assertOk();

        $this->assertEqualsWithDelta(800, $this->debts($supplier), 0.001);
    }

    public function test_deleting_without_recovery_keeps_the_balance(): void
    {
        $store = $this->createStore();
        $customer = $this->createContact($store, 'زبون', ['debts_value' => -500]);

        $id = $this->storePayment($store, $customer, 200, 'قبض');

        $this->asStore($store)->deleteJson("/api/payment/{$id}?money_recovery=0")->assertOk();

        $this->assertEqualsWithDelta(-300, $this->debts($customer), 0.001);
        $this->assertDatabaseMissing('payments', ['id' => $id]);
    }

    public function test_payment_of_soft_deleted_contact_can_be_deleted_with_recovery(): void
    {
        $store = $this->createStore();
        $customer = $this->createContact($store, 'زبون', ['debts_value' => -500]);

        $id = $this->storePayment($store, $customer, 200, 'قبض');
        $customer->delete(); // حذف ناعم

        $this->asStore($store)->deleteJson("/api/payment/{$id}?money_recovery=1")->assertOk();

        // الرصيد يُعكس على جهة الاتصال المحذوفة ناعماً أيضاً
        $this->assertEqualsWithDelta(-500, $this->debts($customer), 0.001);
        $this->assertDatabaseMissing('payments', ['id' => $id]);
    }

    public function test_payment_of_soft_deleted_contact_can_be_deleted_without_recovery(): void
    {
        $store = $this->createStore();
        $customer = $this->createContact($store, 'زبون', ['debts_value' => -500]);

        $id = $this->storePayment($store, $customer, 200, 'قبض');
        $customer->delete();

        $this->asStore($store)->deleteJson("/api/payment/{$id}?money_recovery=0")->assertOk();

        $this->assertDatabaseMissing('payments', ['id' => $id]);
    }
}
