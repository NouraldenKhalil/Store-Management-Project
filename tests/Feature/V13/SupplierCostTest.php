<?php

namespace Tests\Feature\V13;

use Illuminate\Support\Facades\DB;

/**
 * سعر التكلفة عند إنشاء فاتورة مورد.
 *
 * حُدّثت لقاعدة 1.4.0 (§2.1): التكلفة = صافي سعر الوحدة في **أحدث** سطر شراء،
 * بدل المتوسط المرجّح على المخزون السابق الذي كانت تفرضه §3.2 من مواصفات 1.3.
 */
class SupplierCostTest extends V13TestCase
{
    public function test_supplier_invoice_takes_unit_net_and_ignores_previous_stock_and_cost(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10, 'cost_price' => 50]);
        $supplier = $this->createContact($store, 'مورد');

        $billId = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            // unit_net = (10×70 − 100) / 10 = 60
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 70, 'discount' => 100],
        ]);

        // §2.1: صافي سعر الوحدة وحده — المخزون والتكلفة السابقان لا يدخلان
        $this->assertMoney(60, $this->costPrice($product->id));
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

    public function test_stock_level_does_not_affect_cost(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => -3, 'cost_price' => 10]);
        $supplier = $this->createContact($store, 'مورد');

        $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 20],
        ]);

        // المخزون السالب والتكلفة السابقة لا يدخلان: unit_net = (2×20) / 2 = 20
        $this->assertMoney(20, $this->costPrice($product->id));
        $this->assertSame(-1, $this->stock($product->id));
    }

    public function test_same_product_on_two_supplier_lines_takes_the_last_line(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');

        $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 10],
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 20],
        ]);

        // §2.1: أحدث سطر داخل الفاتورة نفسها (أكبر bill_items.id) = 20
        $this->assertMoney(20, $this->costPrice($product->id));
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

    public function test_deleting_the_only_supplier_invoice_keeps_the_last_known_cost(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');

        $billId = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 5, 'price' => 40],
        ]);
        $this->assertMoney(40, $this->costPrice($product->id));

        $this->asStore($store)->deleteJson("/api/bill/{$billId}", ['money_recovery' => 1])->assertOk();

        // §2.1: لم يبقَ أي سطر شراء → لا تُمسّ cost_price
        $this->assertMoney(40, $this->costPrice($product->id));
        $this->assertSame(0, $this->stock($product->id));
        $this->assertMoney(0, $this->balance($supplier->id));
    }
}
