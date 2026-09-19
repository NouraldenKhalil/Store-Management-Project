<?php

namespace Tests\Feature\V13;

use Illuminate\Support\Facades\DB;

/**
 * §3.2 — سعر التكلفة بالمتوسط المتحرك عند إنشاء فاتورة مورد.
 */
class SupplierCostTest extends V13TestCase
{
    public function test_supplier_invoice_applies_moving_average_on_existing_stock_and_cost(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10, 'cost_price' => 50]);
        $supplier = $this->createContact($store, 'مورد');

        $billId = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            // unit_net = (10×70 − 100) / 10 = 60
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 70, 'discount' => 100],
        ]);

        // (10×50 + 10×60) / 20 = 55
        $this->assertMoney(55, $this->costPrice($product->id));
        $this->assertSame(20, $this->stock($product->id));
        $this->assertMoney(600, $this->bill($billId)->total_value);
        // مورد غير مدفوعة: debts_value += total
        $this->assertMoney(600, $this->balance($supplier->id));
        // سطر الشراء لا يحمل تكلفة
        $this->assertNull($this->billItems($billId)[0]->cost);
    }

    public function test_supplier_invoice_from_zero_cost_takes_unit_net(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 5, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');

        $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 4, 'price' => 25, 'discount' => 10],
        ]);

        // cost_prev = 0 → new_cost = unit_net = (4×25 − 10) / 4 = 22.5 (المخزون السابق لا يدخل)
        $this->assertMoney(22.5, $this->costPrice($product->id));
        $this->assertSame(9, $this->stock($product->id));
    }

    public function test_negative_stock_counts_as_zero_in_moving_average(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => -3, 'cost_price' => 10]);
        $supplier = $this->createContact($store, 'مورد');

        $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 20],
        ]);

        // stock_prev = max(−3, 0) = 0 → (0×10 + 2×20) / 2 = 20
        $this->assertMoney(20, $this->costPrice($product->id));
        $this->assertSame(-1, $this->stock($product->id));
    }

    public function test_same_product_on_two_supplier_lines_averages_line_by_line(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');

        $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 10],
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 20],
        ]);

        // السطر 1: 0 → 10 · السطر 2: (10×10 + 10×20) / 20 = 15
        $this->assertMoney(15, $this->costPrice($product->id));
        $this->assertSame(20, $this->stock($product->id));
    }

    public function test_paid_supplier_invoice_creates_out_payment_and_leaves_balance(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');

        $billId = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 3, 'price' => 30, 'discount' => 9],
        ], paid: 1);

        $this->assertMoney(0, $this->balance($supplier->id));
        $payment = DB::table('payments')->where('bill_id', $billId)->first();
        $this->assertNotNull($payment);
        $this->assertSame('دفع', $payment->direction);
        $this->assertMoney(81, $payment->value);
        $this->assertMoney(27, $this->costPrice($product->id));
    }

    public function test_deleting_supplier_invoice_does_not_change_cost_price(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');

        $billId = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 5, 'price' => 40],
        ]);
        $this->assertMoney(40, $this->costPrice($product->id));

        $this->asStore($store)->deleteJson("/api/bill/{$billId}", ['money_recovery' => 1])->assertOk();

        $this->assertMoney(40, $this->costPrice($product->id));
        $this->assertSame(0, $this->stock($product->id));
        $this->assertMoney(0, $this->balance($supplier->id));
    }
}
