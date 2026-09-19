<?php

namespace Tests\Feature\V13;

use Illuminate\Support\Facades\DB;

/**
 * §2.12 — تقرير الأرباح على بيانات صغيرة محسوبة يدوياً.
 */
class ProfitsReportTest extends V13TestCase
{
    public function test_profits_summary_and_movements_on_small_fixture(): void
    {
        $store = $this->createStore();
        $p = $this->createProduct($store, ['name' => 'زيت زيتون', 'quantity' => 0, 'cost_price' => 0]);
        $q = $this->createProduct($store, ['name' => 'ملح', 'quantity' => 5, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');
        $customer = $this->createContact($store, 'زبون', ['name' => 'طارق']);

        // شراء داخل الفترة: لا يدخل المبيعات، لكنه يضبط cost_price = 60
        $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $p->id, 'quantity' => 20, 'price' => 60],
        ], createdAt: '2026-08-01 08:00:00');
        $this->assertMoney(60, $this->costPrice($p->id));

        // بيع قبل الفترة: لا يدخل
        $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $p->id, 'quantity' => 1, 'price' => 100],
        ], createdAt: '2026-07-31 23:00:00');

        // بيع بحسم: revenue 3×100 − 30 = 270 · cost 3×60 = 180
        $saleId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $p->id, 'quantity' => 3, 'price' => 100, 'discount' => 30],
        ], createdAt: '2026-08-10 10:00:00', note: 'بيع بحسم');

        // بيع لزبون عام بسطرين: P (100، تكلفة 60) و Q (10، تكلفة غير معروفة)
        $this->createBillViaApi($store, 'زبون عام', null, [
            ['product_id' => $p->id, 'quantity' => 1, 'price' => 100],
            ['product_id' => $q->id, 'quantity' => 1, 'price' => 10],
        ], paid: 1, createdAt: '2026-08-11 10:00:00');

        // مرتجع: revenue 100 · cost 60
        $returnId = $this->createReturnViaApi($store, $customer->id, [
            ['product_id' => $p->id, 'quantity' => 1, 'price' => 100],
        ], createdAt: '2026-08-12 10:00:00');

        // مصروف 50 يُطرح · سحب 1000 لا يُطرح
        $this->asStore($store)->postJson('/api/expense/store', [
            'value' => 50, 'note' => 'نقل', 'created_at' => '2026-08-15 10:00:00',
        ])->assertStatus(201);
        $this->asStore($store)->postJson('/api/expense/store', [
            'value' => 1000, 'kind' => 'سحب', 'created_at' => '2026-08-16 10:00:00',
        ])->assertStatus(201);

        // التاريخ النهائي بلا وقت يُعتبر نهاية اليوم
        $response = $this->asStore($store)
            ->getJson('/api/report/profits?created_at_from=2026-08-01&created_at_to=2026-08-31')
            ->assertOk();

        $summary = $response->json('data.summary');
        $this->assertMoney(380, $summary['sales_revenue']);     // 270 + 100 + 10
        $this->assertMoney(100, $summary['returns_revenue']);
        $this->assertMoney(280, $summary['net_revenue']);
        $this->assertMoney(240, $summary['cogs']);              // 180 + 60 + 0
        $this->assertMoney(60, $summary['returns_cogs']);
        $this->assertMoney(180, $summary['net_cogs']);
        $this->assertMoney(100, $summary['gross_profit']);
        $this->assertMoney(50, $summary['expenses']);           // السحب ليس مصروفاً
        $this->assertMoney(50, $summary['net_profit']);
        $this->assertSame(1, $summary['unknown_cost_lines']);   // سطر Q

        $movements = $response->json('data.movements');
        $this->assertCount(5, $movements);   // 3 سطور بيع + مرتجع + مصروف (لا سحب)
        $this->assertSame(['مبيع', 'مبيع', 'مبيع', 'مرتجع', 'مصروف'], array_column($movements, 'type'));

        $dates = array_column($movements, 'created_at');
        $sorted = $dates;
        sort($sorted);
        $this->assertSame($sorted, $dates, 'movements must be sorted by created_at ascending');

        $sale = $movements[0];
        $this->assertSame($saleId, $sale['document_id']);
        $this->assertSame('طارق', $sale['contact_name']);
        $this->assertSame('زيت زيتون', $sale['product_name']);
        $this->assertSame(3, $sale['quantity']);
        $this->assertMoney(100, $sale['price']);
        $this->assertMoney(30, $sale['discount']);
        $this->assertMoney(270, $sale['revenue']);
        $this->assertMoney(180, $sale['cost']);
        $this->assertMoney(90, $sale['profit']);
        $this->assertSame('بيع بحسم', $sale['note']);

        $publicLines = array_values(array_filter($movements, fn ($m) => $m['type'] === 'مبيع' && $m['contact_name'] === 'زبون عام'));
        $this->assertCount(2, $publicLines);

        $return = $movements[3];
        $this->assertSame($returnId, $return['document_id']);
        $this->assertMoney(-100, $return['revenue']);
        $this->assertMoney(-60, $return['cost']);
        $this->assertMoney(-40, $return['profit']);
        $this->assertSame(1, $return['quantity']);

        $expense = $movements[4];
        $this->assertNull($expense['product_name']);
        $this->assertMoney(0, $expense['revenue']);
        $this->assertMoney(50, $expense['cost']);
        $this->assertMoney(-50, $expense['profit']);
    }

    public function test_legacy_return_on_a_sale_bill_counts_as_a_sales_return(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10, 'cost_price' => 4]);
        $customer = $this->createContact($store, 'زبون');

        $saleId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 5, 'price' => 10],
        ], createdAt: '2026-08-10 10:00:00');

        $returnId = (int) DB::table('bill_returns')->insertGetId([
            'bill_id' => $saleId, 'contact_id' => $customer->id, 'total_value' => 20,
            'refund_method' => 'رصيد', 'created_at' => '2026-08-11 10:00:00', 'store_id' => $store->id,
        ]);
        DB::table('bill_return_items')->insert([
            'bill_return_id' => $returnId, 'product_id' => $product->id, 'quantity' => 2, 'price' => 10,
            'cost' => 4, 'created_at' => '2026-08-11 10:00:00', 'store_id' => $store->id,
        ]);

        $summary = $this->asStore($store)
            ->getJson('/api/report/profits?created_at_from=2026-08-01&created_at_to=2026-08-31')
            ->assertOk()
            ->json('data.summary');

        $this->assertMoney(50, $summary['sales_revenue']);
        $this->assertMoney(20, $summary['returns_revenue']);
        $this->assertMoney(20, $summary['cogs']);
        $this->assertMoney(8, $summary['returns_cogs']);
        $this->assertMoney(18, $summary['gross_profit']);   // (50 − 20) − (20 − 8)
        $this->assertMoney(18, $summary['net_profit']);
    }

    public function test_default_period_is_current_month_to_now(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10, 'cost_price' => 1]);

        $this->createBillViaApi($store, 'زبون عام', null, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 10],
        ], paid: 1, createdAt: now()->startOfMonth()->addMinute()->format('Y-m-d H:i:s'));
        $this->createBillViaApi($store, 'زبون عام', null, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 1000],
        ], paid: 1, createdAt: now()->startOfMonth()->subMinute()->format('Y-m-d H:i:s'));

        $summary = $this->asStore($store)->getJson('/api/report/profits')->assertOk()->json('data.summary');
        $this->assertMoney(10, $summary['sales_revenue']);
    }

    public function test_profits_are_scoped_to_the_current_store(): void
    {
        $storeA = $this->createStore();
        $storeB = $this->createStore();
        $productA = $this->createProduct($storeA, ['quantity' => 10, 'cost_price' => 1]);

        $this->createBillViaApi($storeA, 'زبون عام', null, [
            ['product_id' => $productA->id, 'quantity' => 2, 'price' => 50],
        ], paid: 1, createdAt: '2026-08-10 10:00:00');

        $summary = $this->asStore($storeB)
            ->getJson('/api/report/profits?created_at_from=2026-08-01&created_at_to=2026-08-31')
            ->assertOk()
            ->json('data.summary');

        $this->assertMoney(0, $summary['sales_revenue']);
        $this->assertSame(0, $summary['unknown_cost_lines']);
    }
}
