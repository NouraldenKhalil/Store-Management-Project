<?php

namespace Tests\Feature\V13;

use Illuminate\Support\Facades\DB;

/**
 * §3.4 — حذف الفاتورة المدفوعة لا يعدّل الرصيد (لم يتغيّر عند إنشائها).
 */
class InvoiceDeleteTest extends V13TestCase
{
    public function test_deleting_paid_private_invoice_with_money_recovery_keeps_balance_and_removes_payment(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);
        $customer = $this->createContact($store, 'زبون', ['debts_value' => -75]);

        $billId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 100, 'discount' => 20],
        ], paid: 1);
        $this->assertSame(1, DB::table('payments')->where('bill_id', $billId)->count());
        $this->assertMoney(-75, $this->balance($customer->id));
        $this->assertSame(8, $this->stock($product->id));

        $this->asStore($store)->deleteJson("/api/bill/{$billId}", ['money_recovery' => 1])
            ->assertOk()
            ->assertJson(['success' => true, 'message' => 'تم حذف الفاتورة بنجاح']);

        $this->assertNull($this->bill($billId));
        $this->assertSame(0, DB::table('payments')->count());
        // الرصيد لم يتغيّر: لا يُضاف للزبون رصيد لم يكن له
        $this->assertMoney(-75, $this->balance($customer->id));
        // المخزون يعود
        $this->assertSame(10, $this->stock($product->id));
    }

    public function test_deleting_paid_supplier_invoice_with_money_recovery_keeps_balance(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0]);
        $supplier = $this->createContact($store, 'مورد', ['debts_value' => 40]);

        $billId = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 5, 'price' => 30],
        ], paid: 1);

        $this->asStore($store)->deleteJson("/api/bill/{$billId}", ['money_recovery' => 1])->assertOk();

        $this->assertMoney(40, $this->balance($supplier->id));
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, $this->stock($product->id));
    }

    public function test_deleting_unpaid_private_invoice_with_money_recovery_reverses_balance(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);
        $customer = $this->createContact($store, 'زبون');

        $billId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 3, 'price' => 50, 'discount' => 30],
        ]);
        $this->assertMoney(-120, $this->balance($customer->id));

        $this->asStore($store)->deleteJson("/api/bill/{$billId}", ['money_recovery' => 1])->assertOk();

        $this->assertMoney(0, $this->balance($customer->id));
        $this->assertSame(10, $this->stock($product->id));
    }

    public function test_deleting_without_money_recovery_touches_neither_balance_nor_stock(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);
        $customer = $this->createContact($store, 'زبون');

        $billId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 3, 'price' => 50],
        ]);

        $this->asStore($store)->deleteJson("/api/bill/{$billId}", ['money_recovery' => 0])->assertOk();

        $this->assertNull($this->bill($billId));
        $this->assertMoney(-150, $this->balance($customer->id));
        $this->assertSame(7, $this->stock($product->id));
    }

    public function test_money_recovery_is_required(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);

        $billId = $this->createBillViaApi($store, 'زبون عام', null, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 10],
        ], paid: 1);

        $this->assertApiError($this->asStore($store)->deleteJson("/api/bill/{$billId}"), 422);
        $this->assertNotNull($this->bill($billId));
    }
}
