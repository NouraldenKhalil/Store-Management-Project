<?php

namespace Tests\Feature\V14;

use Illuminate\Support\Facades\DB;

/**
 * §2 — سعر التكلفة = صافي سعر الوحدة في أحدث سطر شراء **موجود** للمنتج،
 * يُعاد حسابه من قاعدة البيانات بعد كل إنشاء/تعديل/حذف لفاتورة مورد.
 */
class LastPurchaseCostTest extends V14TestCase
{
    /** الحالة 3 من §5 */
    public function test_supplier_invoice_sets_cost_to_its_own_net_price(): void
    {
        $store = $this->createStore();
        // مخزون وتكلفة سابقان: القاعدة الجديدة تتجاهلهما تماماً (لا متوسط مرجّح)
        $product = $this->createProduct($store, ['quantity' => 10, 'cost_price' => 50]);
        $supplier = $this->createContact($store, 'مورد');

        $billId = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            // unit_net = (10×70 − 100) / 10 = 60
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 70, 'discount' => 100],
        ]);

        $this->assertMoney(60, $this->costPrice($product->id));
        $this->assertSame(20, $this->stock($product->id));
        // سطر الشراء لا يحمل تكلفة، والمجموع والرصيد كما هما
        $this->assertNull($this->billItems($billId)[0]->cost);
        $this->assertMoney(600, $this->bill($billId)->total_value);
        $this->assertMoney(600, $this->balance($supplier->id));

        // بيع بعده يلتقط التكلفة الجديدة لحظة الحفظ
        $customer = $this->createContact($store, 'زبون');
        $saleId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 90],
        ], createdAt: '2026-09-11 10:00:00');
        $this->assertMoney(60, $this->billItems($saleId)[0]->cost);
    }

    /** الحالة 4 من §5 */
    public function test_editing_an_older_supplier_invoice_does_not_override_a_newer_purchase(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');

        $older = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 40],
        ], createdAt: '2026-09-01 10:00:00');
        $this->assertMoney(40, $this->costPrice($product->id));

        $newer = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 90],
        ], createdAt: '2026-09-05 10:00:00');
        $this->assertMoney(90, $this->costPrice($product->id));

        // تعديل الفاتورة الأقدم: التكلفة تبقى على الشراء الأحدث
        $this->asStore($store)->postJson("/api/bill/{$older}", [
            'created_at' => '2026-09-01 10:00:00',
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'price' => 55]],
        ])->assertOk();
        $this->assertMoney(90, $this->costPrice($product->id));
        $this->assertSame(20, $this->stock($product->id));

        // وتعديل الأحدث يُطبَّق فوراً (unit_net = (10×120 − 200) / 10 = 100)
        $this->asStore($store)->postJson("/api/bill/{$newer}", [
            'created_at' => '2026-09-05 10:00:00',
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'price' => 120, 'discount' => 200]],
        ])->assertOk();
        $this->assertMoney(100, $this->costPrice($product->id));

        // إخراج المنتج من الفاتورة الأحدث يعيد التكلفة إلى الشراء الأسبق (55)
        $other = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $this->asStore($store)->postJson("/api/bill/{$newer}", [
            'created_at' => '2026-09-05 10:00:00',
            'items' => [['product_id' => $other->id, 'quantity' => 1, 'price' => 10]],
        ])->assertOk();
        $this->assertMoney(55, $this->costPrice($product->id));
        $this->assertMoney(10, $this->costPrice($other->id));
    }

    /** الحالة 5 من §5 */
    public function test_deleting_the_newest_supplier_invoice_falls_back_to_the_previous_purchase(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');

        $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 40],
        ], createdAt: '2026-09-01 10:00:00');

        $newest = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 90],
        ], createdAt: '2026-09-05 10:00:00');
        $this->assertMoney(90, $this->costPrice($product->id));

        $this->asStore($store)->deleteJson("/api/bill/{$newest}", ['money_recovery' => 1])->assertOk();

        $this->assertMoney(40, $this->costPrice($product->id));
        $this->assertSame(10, $this->stock($product->id));
    }

    public function test_deleting_without_money_recovery_also_refreshes_the_cost(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');

        $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 4, 'price' => 25],
        ], createdAt: '2026-09-01 10:00:00');

        $newest = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 4, 'price' => 75],
        ], createdAt: '2026-09-06 10:00:00');
        $this->assertMoney(75, $this->costPrice($product->id));

        // money_recovery = 0: المخزون لا يتغيّر، لكن سطور الشراء تختفي فتُعاد التكلفة
        $this->asStore($store)->deleteJson("/api/bill/{$newest}", ['money_recovery' => 0])->assertOk();

        $this->assertMoney(25, $this->costPrice($product->id));
        $this->assertSame(8, $this->stock($product->id));
    }

    /** الحالة 6 من §5 */
    public function test_product_without_any_purchase_keeps_its_manual_cost(): void
    {
        $store = $this->createStore();
        $manual = $this->createProduct($store, ['quantity' => 20, 'cost_price' => 12.5]);
        $purchased = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');
        $customer = $this->createContact($store, 'زبون');

        // فاتورة مورد لمنتج آخر لا تمسّ تكلفة المنتج اليدوي
        $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $purchased->id, 'quantity' => 5, 'price' => 33],
        ]);
        $this->assertMoney(12.5, $this->costPrice($manual->id));
        $this->assertMoney(33, $this->costPrice($purchased->id));

        // والبيع لا يغيّر التكلفة، بل يلتقطها في سطر الفاتورة
        $saleId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $manual->id, 'quantity' => 2, 'price' => 40],
        ], createdAt: '2026-09-12 10:00:00');
        $this->assertMoney(12.5, $this->costPrice($manual->id));
        $this->assertMoney(12.5, $this->billItems($saleId)[0]->cost);

        // حذف فاتورة البيع كذلك
        $this->asStore($store)->deleteJson("/api/bill/{$saleId}", ['money_recovery' => 1])->assertOk();
        $this->assertMoney(12.5, $this->costPrice($manual->id));
    }

    public function test_bills_with_the_same_timestamp_are_ordered_by_id(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');

        $first = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 10],
        ], createdAt: '2026-09-07 08:00:00');
        $second = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 30],
        ], createdAt: '2026-09-07 08:00:00');

        $this->assertGreaterThan($first, $second);
        $this->assertMoney(30, $this->costPrice($product->id));

        // وسطرا نفس المنتج داخل فاتورة واحدة: الأخير (أكبر bill_items.id) هو المعتمد
        $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 100],
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 200],
        ], createdAt: '2026-09-08 08:00:00');
        $this->assertMoney(200, $this->costPrice($product->id));
    }

    public function test_the_cost_never_comes_from_a_sale_bill(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');
        $customer = $this->createContact($store, 'زبون');

        $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 20],
        ], createdAt: '2026-09-01 10:00:00');

        // بيع بسعر أعلى وبتاريخ لاحق: لا أثر على التكلفة
        $this->createBillViaApi($store, 'زبون عام', null, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 500],
        ], paid: 1, createdAt: '2026-09-20 10:00:00');
        $this->assertMoney(20, $this->costPrice($product->id));

        // ولا مرتجع الزبون
        $this->createReturnViaApi($store, $customer->id, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 500],
        ], createdAt: '2026-09-21 10:00:00');
        $this->assertMoney(20, $this->costPrice($product->id));

        $this->assertSame(0, DB::table('bill_items')
            ->join('bills', 'bills.id', '=', 'bill_items.bill_id')
            ->where('bills.type', 'مورد')
            ->whereNotNull('bill_items.cost')
            ->count());
    }
}
