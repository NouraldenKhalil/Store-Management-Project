<?php

namespace Tests\Feature\V22;

use Tests\Feature\V13\V13TestCase;

/**
 * الرصيد السابق والحالي على الفاتورة المدفوعة.
 *
 * الفاتورة المدفوعة تُنشئ دفعة تلقائية بنفس التاريخ. «بعد» يشمل الاثنين
 * (أثرهما صفر)، فكان «قبل» = بعد − أثر الفاتورة وحدها يُظهر رصيداً سابقاً
 * خاطئاً بقيمة الفاتورة.
 */
class PaidBillBalanceTest extends V13TestCase
{
    private function balances($store, int $billId): array
    {
        $bill = $this->asStore($store)->getJson("/api/bill/$billId")->assertOk();

        return [
            (float) $bill->json('data.bill.balance_before'),
            (float) $bill->json('data.bill.balance_after'),
        ];
    }

    public function test_a_paid_customer_bill_leaves_the_balance_unchanged(): void
    {
        $store = $this->createStore('متجر');
        $contact = $this->createContact($store, 'زبون');
        $product = $this->createProduct($store, ['quantity' => 100, 'price' => 50]);

        // عليه 300 من فاتورة سابقة غير مدفوعة.
        $this->createBillViaApi($store, 'زبون خاص', $contact->id, [
            ['product_id' => $product->id, 'quantity' => 6, 'price' => 50],
        ], 0, '2026-09-01 10:00:00');

        $paidId = $this->createBillViaApi($store, 'زبون خاص', $contact->id, [
            ['product_id' => $product->id, 'quantity' => 4, 'price' => 50],
        ], 1, '2026-09-10 10:00:00');

        [$before, $after] = $this->balances($store, $paidId);

        $this->assertEqualsWithDelta(-300.0, $before, 0.001);
        $this->assertEqualsWithDelta(-300.0, $after, 0.001);
        $this->assertEqualsWithDelta($this->balance($contact->id), $after, 0.001);
    }

    public function test_a_paid_supplier_bill_leaves_the_balance_unchanged(): void
    {
        $store = $this->createStore('متجر');
        $supplier = $this->createContact($store, 'مورد');
        $product = $this->createProduct($store, ['quantity' => 0, 'price' => 50]);

        $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 100],
        ], 0, '2026-09-01 10:00:00');

        $paidId = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 5, 'price' => 100],
        ], 1, '2026-09-10 10:00:00');

        [$before, $after] = $this->balances($store, $paidId);

        $this->assertEqualsWithDelta(200.0, $before, 0.001);
        $this->assertEqualsWithDelta(200.0, $after, 0.001);
    }

    public function test_a_later_partial_payment_does_not_change_the_bill_balances(): void
    {
        $store = $this->createStore('متجر');
        $contact = $this->createContact($store, 'زبون');
        $product = $this->createProduct($store, ['quantity' => 100, 'price' => 50]);

        $billId = $this->createBillViaApi($store, 'زبون خاص', $contact->id, [
            ['product_id' => $product->id, 'quantity' => 4, 'price' => 50],
        ], 0, '2026-09-10 10:00:00');

        // دفعة على الفاتورة بعد يوم — لا تخصّ لحظة الفاتورة.
        $this->asStore($store)->postJson('/api/payment/store', [
            'contact_id' => $contact->id,
            'bill_id' => $billId,
            'value' => 50,
            'direction' => 'قبض',
            'created_at' => '2026-09-11 10:00:00',
        ])->assertSuccessful();

        [$before, $after] = $this->balances($store, $billId);

        $this->assertEqualsWithDelta(0.0, $before, 0.001);
        $this->assertEqualsWithDelta(-200.0, $after, 0.001);
    }
}
