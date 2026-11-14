<?php

namespace Tests\Feature\V22;

use App\Models\Contact;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Tests\Feature\V13\V13TestCase;

/**
 * /api/stats/* — بيانات صغيرة محسوبة يدوياً (الفترة 2026-03-01 .. 2026-03-10).
 *
 * 2026-03-01 يوم أحد → اثنين أسبوعه 2026-02-23.
 *
 * شراء  03-02 08:00  مورد S: P 50×6 = 300 · Q 10×20 = 200 (مدفوع → دفعة 'دفع' 500)
 * B1    03-02 10:00  زبون خاص C1: P 5×10 = 50 (تكلفة 30) · Q 1×100 = 100 (تكلفة 20)  مدفوع → 'قبض' 150
 * B2    03-03 11:00  زبون خاص C2: P 10×10 − 10 = 90 (تكلفة 60)
 * B3    03-03 12:00  زبون عام: P 2×10 = 20 (تكلفة 12)
 * R1    03-04 10:00  مرتجع C1: P 1×10 = 10 (تكلفة 6)
 * دفعة 03-05 10:00  C2 'قبض' 50
 * B4    03-09 10:00  زبون خاص C1: Q 2×100 = 200 (تكلفة 40)
 * خارج الفترة: 02-27 (C1، P 3×10) و 03-11 (C2، P 4×10)
 *
 * المبيعات 460 − مرتجع 10 = 450 · التكلفة 162 − 6 = 156 · الربح 294
 */
class StatisticsTest extends V13TestCase
{
    private Store $store;
    private Store $other;
    private Product $p;
    private Product $q;
    private Contact $c1;
    private Contact $c2;
    private Contact $supplier;
    private Product $otherProduct;
    private Contact $otherCustomer;
    private Contact $otherSupplier;

    private const RANGE = 'from=2026-03-01&to=2026-03-10';

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = $this->createStore();
        $this->p = $this->createProduct($this->store, ['name' => 'سكر', 'quantity' => 100, 'price' => 10, 'cost_price' => 6]);
        $this->q = $this->createProduct($this->store, ['name' => 'شاي', 'quantity' => 100, 'price' => 100, 'cost_price' => 20]);
        $this->c1 = $this->createContact($this->store, 'زبون', ['name' => 'أحمد']);
        $this->c2 = $this->createContact($this->store, 'زبون', ['name' => 'سامر']);
        $this->supplier = $this->createContact($this->store, 'مورد', ['name' => 'المورد']);

        $this->createBillViaApi($this->store, 'مورد', $this->supplier->id, [
            ['product_id' => $this->p->id, 'quantity' => 50, 'price' => 6],
            ['product_id' => $this->q->id, 'quantity' => 10, 'price' => 20],
        ], paid: 1, createdAt: '2026-03-02 08:00:00');

        $this->createBillViaApi($this->store, 'زبون خاص', $this->c1->id, [
            ['product_id' => $this->p->id, 'quantity' => 3, 'price' => 10],
        ], createdAt: '2026-02-27 10:00:00');

        $this->createBillViaApi($this->store, 'زبون خاص', $this->c1->id, [
            ['product_id' => $this->p->id, 'quantity' => 5, 'price' => 10],
            ['product_id' => $this->q->id, 'quantity' => 1, 'price' => 100],
        ], paid: 1, createdAt: '2026-03-02 10:00:00');

        $this->createBillViaApi($this->store, 'زبون خاص', $this->c2->id, [
            ['product_id' => $this->p->id, 'quantity' => 10, 'price' => 10, 'discount' => 10],
        ], createdAt: '2026-03-03 11:00:00');

        $this->createBillViaApi($this->store, 'زبون عام', null, [
            ['product_id' => $this->p->id, 'quantity' => 2, 'price' => 10],
        ], paid: 1, createdAt: '2026-03-03 12:00:00');

        $this->createReturnViaApi($this->store, $this->c1->id, [
            ['product_id' => $this->p->id, 'quantity' => 1, 'price' => 10],
        ], createdAt: '2026-03-04 10:00:00');

        $this->asStore($this->store)->postJson('/api/payment/store', [
            'contact_id' => $this->c2->id,
            'value' => 50,
            'direction' => 'قبض',
            'created_at' => '2026-03-05 10:00:00',
        ])->assertStatus(201);

        $this->createBillViaApi($this->store, 'زبون خاص', $this->c1->id, [
            ['product_id' => $this->q->id, 'quantity' => 2, 'price' => 100],
        ], createdAt: '2026-03-09 10:00:00');

        $this->createBillViaApi($this->store, 'زبون خاص', $this->c2->id, [
            ['product_id' => $this->p->id, 'quantity' => 4, 'price' => 10],
        ], createdAt: '2026-03-11 10:00:00');

        // متجر آخر بحركات داخل الفترة نفسها — يجب ألا تُحتسب أبداً
        $this->other = $this->createStore('آخر');
        $this->otherProduct = $this->createProduct($this->other, ['quantity' => 100, 'price' => 1000, 'cost_price' => 1]);
        $this->otherCustomer = $this->createContact($this->other, 'زبون');
        $this->otherSupplier = $this->createContact($this->other, 'مورد');
        $this->createBillViaApi($this->other, 'مورد', $this->otherSupplier->id, [
            ['product_id' => $this->otherProduct->id, 'quantity' => 30, 'price' => 1],
        ], paid: 1, createdAt: '2026-03-02 09:00:00');
        $this->createBillViaApi($this->other, 'زبون خاص', $this->otherCustomer->id, [
            ['product_id' => $this->otherProduct->id, 'quantity' => 7, 'price' => 1000],
        ], paid: 1, createdAt: '2026-03-03 09:00:00');
        $this->createReturnViaApi($this->other, $this->otherCustomer->id, [
            ['product_id' => $this->otherProduct->id, 'quantity' => 1, 'price' => 1000],
        ], createdAt: '2026-03-04 09:00:00');
    }

    private function unitName(Product $product): string
    {
        return (string) DB::table('units')->where('id', $product->unit_id)->value('name');
    }

    /* ------------------------------ 1. overview ------------------------------ */

    public function test_overview_totals_and_daily_series(): void
    {
        $data = $this->asStore($this->store)
            ->getJson('/api/stats/overview?' . self::RANGE)
            ->assertOk()
            ->assertJson(['success' => true, 'status_code' => 200])
            ->json('data');

        $totals = $data['totals'];
        $this->assertMoney(450, $totals['sales']);
        $this->assertMoney(156, $totals['cost']);
        $this->assertMoney(294, $totals['profit']);
        $this->assertMoney(65.33, $totals['margin_percent']);
        $this->assertMoney(500, $totals['purchases']);
        $this->assertMoney(10, $totals['returns']);
        $this->assertSame(4, $totals['bills_count']);
        $this->assertSame(2, $totals['customers_count']);
        $this->assertMoney(112.5, $totals['avg_bill']);
        $this->assertMoney(200, $totals['payments_in']);
        $this->assertMoney(500, $totals['payments_out']);

        // يومي: 10 فترات، كلها معبّأة ومرتبة
        $series = $data['series'];
        $this->assertEquals([
            '2026-03-01', '2026-03-02', '2026-03-03', '2026-03-04', '2026-03-05',
            '2026-03-06', '2026-03-07', '2026-03-08', '2026-03-09', '2026-03-10',
        ], array_column($series, 'period'));

        $byPeriod = array_column($series, null, 'period');
        $this->assertMoney(0, $byPeriod['2026-03-01']['sales']);
        $this->assertMoney(0, $byPeriod['2026-03-01']['profit']);
        $this->assertMoney(0, $byPeriod['2026-03-01']['purchases']);
        $this->assertMoney(150, $byPeriod['2026-03-02']['sales']);
        $this->assertMoney(100, $byPeriod['2026-03-02']['profit']);
        $this->assertMoney(500, $byPeriod['2026-03-02']['purchases']);
        $this->assertMoney(110, $byPeriod['2026-03-03']['sales']);
        $this->assertMoney(38, $byPeriod['2026-03-03']['profit']);
        $this->assertMoney(-10, $byPeriod['2026-03-04']['sales']);   // المرتجع في يومه
        $this->assertMoney(-4, $byPeriod['2026-03-04']['profit']);
        $this->assertMoney(200, $byPeriod['2026-03-09']['sales']);
        $this->assertMoney(160, $byPeriod['2026-03-09']['profit']);
        $this->assertMoney(0, $byPeriod['2026-03-10']['sales']);

        $this->assertMoney(450, array_sum(array_column($series, 'sales')));
        $this->assertMoney(294, array_sum(array_column($series, 'profit')));
    }

    public function test_overview_week_and_month_grouping(): void
    {
        $series = $this->asStore($this->store)
            ->getJson('/api/stats/overview?' . self::RANGE . '&group=week')
            ->assertOk()->json('data.series');

        // 2026-03-01 أحد → أسبوعه يبدأ 02-23؛ بيع 02-27 خارج الفترة لا يُحتسب
        $this->assertSame(['2026-02-23', '2026-03-02', '2026-03-09'], array_column($series, 'period'));
        $this->assertMoney(0, $series[0]['sales']);
        $this->assertMoney(250, $series[1]['sales']);
        $this->assertMoney(134, $series[1]['profit']);
        $this->assertMoney(500, $series[1]['purchases']);
        $this->assertMoney(200, $series[2]['sales']);
        $this->assertMoney(160, $series[2]['profit']);
        $this->assertMoney(0, $series[2]['purchases']);

        $series = $this->asStore($this->store)
            ->getJson('/api/stats/overview?from=2026-01-15&to=2026-04-02&group=month')
            ->assertOk()->json('data.series');
        $this->assertSame(['2026-01', '2026-02', '2026-03', '2026-04'], array_column($series, 'period'));
        $this->assertMoney(0, $series[0]['sales']);
        $this->assertMoney(30, $series[1]['sales']);    // بيع 02-27
        $this->assertMoney(490, $series[2]['sales']);   // 450 + بيع 03-11 (40)
        $this->assertMoney(0, $series[3]['sales']);
    }

    public function test_overview_equals_profit_report(): void
    {
        foreach ([['2026-03-01', '2026-03-10'], ['2026-02-01', '2026-03-31'], ['2026-03-04', '2026-03-04']] as [$from, $to]) {
            $stats = $this->asStore($this->store)
                ->getJson("/api/stats/overview?from=$from&to=$to")
                ->assertOk()->json('data.totals');
            $report = $this->asStore($this->store)
                ->getJson("/api/report/profits?created_at_from=$from&created_at_to=$to")
                ->assertOk()->json('data.summary');

            $this->assertEquals($report['net_revenue'], $stats['sales'], "sales $from..$to");
            $this->assertEquals($report['net_cogs'], $stats['cost'], "cost $from..$to");
            $this->assertEquals($report['gross_profit'], $stats['profit'], "profit $from..$to");
            $this->assertEquals($report['returns_revenue'], $stats['returns'], "returns $from..$to");
        }
    }

    public function test_overview_empty_range_is_zero_filled(): void
    {
        $data = $this->asStore($this->store)
            ->getJson('/api/stats/overview?from=2025-01-01&to=2025-01-03')
            ->assertOk()->json('data');

        $this->assertSame(0, $data['totals']['bills_count']);
        $this->assertMoney(0, $data['totals']['sales']);
        $this->assertMoney(0, $data['totals']['margin_percent']);
        $this->assertMoney(0, $data['totals']['avg_bill']);
        $this->assertSame(['2025-01-01', '2025-01-02', '2025-01-03'], array_column($data['series'], 'period'));
        foreach ($data['series'] as $point) {
            $this->assertSame(['period', 'sales', 'profit', 'purchases'], array_keys($point));
        }
    }

    /* ------------------------------ 2. products/top ------------------------------ */

    public function test_top_products(): void
    {
        $products = $this->asStore($this->store)
            ->getJson('/api/stats/products/top?' . self::RANGE)   // sort=quantity افتراضياً
            ->assertOk()->json('data.products');

        $this->assertSame([$this->p->id, $this->q->id], array_column($products, 'product_id'));
        $this->assertEquals([
            'product_id' => $this->p->id,
            'name' => 'سكر',
            'unit' => $this->unitName($this->p),
            'quantity' => 16,              // 5 + 10 + 2 − 1
            'sales' => 150.0,
            'cost' => 96.0,
            'profit' => 54.0,
            'margin_percent' => 36.0,
            'returned_quantity' => 1,
        ], $products[0]);
        $this->assertSame(3, $products[1]['quantity']);
        $this->assertMoney(300, $products[1]['sales']);
        $this->assertMoney(240, $products[1]['profit']);
        $this->assertMoney(80, $products[1]['margin_percent']);

        $sorted = $this->asStore($this->store)
            ->getJson('/api/stats/products/top?' . self::RANGE . '&sort=sales')
            ->assertOk()->json('data.products');
        $this->assertSame([$this->q->id, $this->p->id], array_column($sorted, 'product_id'));

        $limited = $this->asStore($this->store)
            ->getJson('/api/stats/products/top?' . self::RANGE . '&sort=profit&limit=1')
            ->assertOk()->json('data.products');
        $this->assertSame([$this->q->id], array_column($limited, 'product_id'));
    }

    public function test_top_products_include_soft_deleted_product_name(): void
    {
        DB::table('products')->where('id', $this->p->id)->update(['deleted_at' => now()]);

        $products = $this->asStore($this->store)
            ->getJson('/api/stats/products/top?' . self::RANGE)
            ->assertOk()->json('data.products');

        $this->assertSame('سكر', $products[0]['name']);
    }

    /* ------------------------------ 3. products/movement ------------------------------ */

    public function test_products_movement(): void
    {
        $products = $this->asStore($this->store)
            ->getJson('/api/stats/products/movement?' . self::RANGE . '&product_ids=' . $this->q->id . ',' . $this->p->id)
            ->assertOk()->json('data.products');

        // بالترتيب المطلوب
        $this->assertSame([$this->q->id, $this->p->id], array_column($products, 'product_id'));

        $p = $products[1];
        $this->assertSame('سكر', $p['name']);
        $this->assertSame($this->unitName($this->p), $p['unit']);
        $this->assertEquals(['sold' => 16, 'purchased' => 50, 'returned' => 1, 'sales' => 150.0], $p['totals']);
        $this->assertCount(10, $p['series']);
        $byPeriod = array_column($p['series'], null, 'period');
        $this->assertEquals(['period' => '2026-03-02', 'sold' => 5, 'purchased' => 50, 'sales' => 50.0], $byPeriod['2026-03-02']);
        $this->assertEquals(['period' => '2026-03-03', 'sold' => 12, 'purchased' => 0, 'sales' => 110.0], $byPeriod['2026-03-03']);
        $this->assertEquals(['period' => '2026-03-04', 'sold' => -1, 'purchased' => 0, 'sales' => -10.0], $byPeriod['2026-03-04']);
        $this->assertEquals(['period' => '2026-03-01', 'sold' => 0, 'purchased' => 0, 'sales' => 0.0], $byPeriod['2026-03-01']);

        $q = $products[0];
        $this->assertEquals(['sold' => 3, 'purchased' => 10, 'returned' => 0, 'sales' => 300.0], $q['totals']);

        // كل السلاسل لها الفترات نفسها
        $this->assertSame(array_column($p['series'], 'period'), array_column($q['series'], 'period'));
    }

    /* ------------------------------ 4. customers/top ------------------------------ */

    public function test_top_customers(): void
    {
        $customers = $this->asStore($this->store)
            ->getJson('/api/stats/customers/top?' . self::RANGE)
            ->assertOk()->json('data.customers');

        // الزبون العام مستبعد؛ بيع C2 في 03-11 خارج الفترة
        $this->assertEquals([
            [
                'contact_id' => $this->c1->id,
                'name' => 'أحمد',
                'bills_count' => 2,
                'quantity' => 7,            // 5 + 1 + 2 − 1
                'sales' => 340.0,           // 150 + 200 − 10
                'profit' => 256.0,          // 340 − (30 + 20 + 40 − 6)
                'last_purchase_at' => '2026-03-09 10:00:00',
            ],
            [
                'contact_id' => $this->c2->id,
                'name' => 'سامر',
                'bills_count' => 1,
                'quantity' => 10,
                'sales' => 90.0,
                'profit' => 30.0,
                'last_purchase_at' => '2026-03-03 11:00:00',
            ],
        ], $customers);

        $limited = $this->asStore($this->store)
            ->getJson('/api/stats/customers/top?' . self::RANGE . '&sort=bills&limit=1')
            ->assertOk()->json('data.customers');
        $this->assertSame([$this->c1->id], array_column($limited, 'contact_id'));
    }

    /* ------------------------------ 5. customers/compare ------------------------------ */

    public function test_customers_compare(): void
    {
        $customers = $this->asStore($this->store)
            ->getJson('/api/stats/customers/compare?' . self::RANGE . '&group=week&contact_ids=' . $this->c2->id . ',' . $this->c1->id)
            ->assertOk()->json('data.customers');

        $this->assertEquals([
            [
                'contact_id' => $this->c2->id,
                'name' => 'سامر',
                'totals' => ['sales' => 90.0, 'bills_count' => 1, 'profit' => 30.0],
                'series' => [
                    ['period' => '2026-02-23', 'sales' => 0.0],
                    ['period' => '2026-03-02', 'sales' => 90.0],
                    ['period' => '2026-03-09', 'sales' => 0.0],
                ],
            ],
            [
                'contact_id' => $this->c1->id,
                'name' => 'أحمد',
                'totals' => ['sales' => 340.0, 'bills_count' => 2, 'profit' => 256.0],
                'series' => [
                    ['period' => '2026-02-23', 'sales' => 0.0],
                    ['period' => '2026-03-02', 'sales' => 140.0],
                    ['period' => '2026-03-09', 'sales' => 200.0],
                ],
            ],
        ], $customers);
    }

    /* ------------------------------ 6. products/{product}/customers ------------------------------ */

    public function test_product_customers(): void
    {
        $data = $this->asStore($this->store)
            ->getJson('/api/stats/products/' . $this->p->id . '/customers?' . self::RANGE)
            ->assertOk()->json('data');

        $this->assertEquals([
            'id' => $this->p->id,
            'name' => 'سكر',
            'unit' => $this->unitName($this->p),
        ], $data['product']);

        $this->assertEquals([
            [
                'contact_id' => $this->c2->id,
                'name' => 'سامر',
                'quantity' => 10,
                'sales' => 90.0,
                'bills_count' => 1,
                'last_purchase_at' => '2026-03-03 11:00:00',
            ],
            [
                'contact_id' => $this->c1->id,
                'name' => 'أحمد',
                'quantity' => 4,            // 5 − مرتجع 1
                'sales' => 40.0,
                'bills_count' => 1,
                'last_purchase_at' => '2026-03-02 10:00:00',
            ],
        ], $data['customers']);
    }

    /* ------------------------------ 7. suppliers/{contact}/products ------------------------------ */

    public function test_supplier_products(): void
    {
        $data = $this->asStore($this->store)
            ->getJson('/api/stats/suppliers/' . $this->supplier->id . '/products?' . self::RANGE)
            ->assertOk()->json('data');

        $this->assertSame(['id' => $this->supplier->id, 'name' => 'المورد'], $data['supplier']);
        $this->assertEquals([
            'purchased_quantity' => 60,
            'purchases_value' => 500.0,
            'sold_quantity' => 19,
            'sales' => 450.0,
            'profit' => 294.0,
        ], $data['totals']);

        $this->assertEquals([
            [
                'product_id' => $this->p->id,
                'name' => 'سكر',
                'unit' => $this->unitName($this->p),
                'purchased_quantity' => 50,
                'purchases_value' => 300.0,
                'sold_quantity' => 16,
                'sales' => 150.0,
                'profit' => 54.0,
                'current_stock' => $this->stock($this->p->id),
                'sell_through_percent' => 32.0,
            ],
            [
                'product_id' => $this->q->id,
                'name' => 'شاي',
                'unit' => $this->unitName($this->q),
                'purchased_quantity' => 10,
                'purchases_value' => 200.0,
                'sold_quantity' => 3,
                'sales' => 300.0,
                'profit' => 240.0,
                'current_stock' => $this->stock($this->q->id),
                'sell_through_percent' => 30.0,
            ],
        ], $data['products']);

        // جهة ليست مورداً → 422
        $this->assertApiError(
            $this->asStore($this->store)->getJson('/api/stats/suppliers/' . $this->c1->id . '/products?' . self::RANGE),
            422
        );

        // 'زبون ومورد' مقبول؛ بلا مشتريات → قائمة فارغة
        $both = $this->createContact($this->store, 'زبون ومورد');
        $empty = $this->asStore($this->store)
            ->getJson('/api/stats/suppliers/' . $both->id . '/products?' . self::RANGE)
            ->assertOk()->json('data');
        $this->assertSame([], $empty['products']);
        $this->assertSame(0, $empty['totals']['purchased_quantity']);
    }

    /* ------------------------------ عزل المتاجر ------------------------------ */

    public function test_other_store_sees_only_its_own_data(): void
    {
        $totals = $this->asStore($this->other)
            ->getJson('/api/stats/overview?' . self::RANGE)
            ->assertOk()->json('data.totals');

        $this->assertMoney(6000, $totals['sales']);    // 7000 − 1000
        $this->assertMoney(30, $totals['purchases']);
        $this->assertSame(1, $totals['bills_count']);

        $products = $this->asStore($this->other)
            ->getJson('/api/stats/products/top?' . self::RANGE)
            ->assertOk()->json('data.products');
        $this->assertSame([$this->otherProduct->id], array_column($products, 'product_id'));

        $customers = $this->asStore($this->other)
            ->getJson('/api/stats/customers/top?' . self::RANGE)
            ->assertOk()->json('data.customers');
        $this->assertSame([$this->otherCustomer->id], array_column($customers, 'contact_id'));
    }

    public function test_foreign_ids_are_rejected(): void
    {
        $api = $this->asStore($this->store);

        $this->assertApiError($api->getJson('/api/stats/products/movement?' . self::RANGE . '&product_ids=' . $this->p->id . ',' . $this->otherProduct->id), 422);
        $this->assertApiError($api->getJson('/api/stats/customers/compare?' . self::RANGE . '&contact_ids=' . $this->otherCustomer->id), 422);
        $this->assertApiError($api->getJson('/api/stats/products/' . $this->otherProduct->id . '/customers?' . self::RANGE), 404);
        $this->assertApiError($api->getJson('/api/stats/suppliers/' . $this->otherSupplier->id . '/products?' . self::RANGE), 404);
    }

    /* ------------------------------ التحقق ------------------------------ */

    public function test_validation(): void
    {
        $api = $this->asStore($this->store);

        // من وإلى إلزاميان
        $this->assertApiError($api->getJson('/api/stats/overview'), 422);
        $this->assertApiError($api->getJson('/api/stats/overview?from=2026-03-01'), 422);
        $this->assertApiError($api->getJson('/api/stats/overview?from=01-03-2026&to=2026-03-10'), 422);

        // to < from
        $this->assertApiError($api->getJson('/api/stats/overview?from=2026-03-10&to=2026-03-01'), 422);

        // أكثر من 366 يوماً مع التجميع اليومي → 422؛ مع الأسبوعي/الشهري مقبول
        $this->assertApiError($api->getJson('/api/stats/overview?from=2026-01-01&to=2027-01-02'), 422);
        $this->assertApiError($api->getJson('/api/stats/overview?from=2026-01-01&to=2027-01-02&group=day'), 422);
        $api->getJson('/api/stats/overview?from=2024-01-01&to=2024-12-31')->assertOk();   // سنة كبيسة = 366 يوماً
        $api->getJson('/api/stats/overview?from=2026-01-01&to=2027-01-02&group=week')->assertOk();
        $api->getJson('/api/stats/overview?from=2026-01-01&to=2027-01-02&group=month')->assertOk();
        $this->assertApiError($api->getJson('/api/stats/overview?' . self::RANGE . '&group=year'), 422);

        // sort / limit
        $this->assertApiError($api->getJson('/api/stats/products/top?' . self::RANGE . '&sort=name'), 422);
        $this->assertApiError($api->getJson('/api/stats/products/top?' . self::RANGE . '&limit=51'), 422);
        $this->assertApiError($api->getJson('/api/stats/products/top?' . self::RANGE . '&limit=0'), 422);
        $this->assertApiError($api->getJson('/api/stats/customers/top?' . self::RANGE . '&sort=quantity'), 422);

        // 1..5 معرّفات
        $ids = [];
        for ($i = 0; $i < 6; $i++) {
            $ids[] = $this->createProduct($this->store)->id;
        }
        $this->assertApiError($api->getJson('/api/stats/products/movement?' . self::RANGE . '&product_ids=' . implode(',', $ids)), 422);
        $api->getJson('/api/stats/products/movement?' . self::RANGE . '&product_ids=' . implode(',', array_slice($ids, 0, 5)))->assertOk();
        $this->assertApiError($api->getJson('/api/stats/products/movement?' . self::RANGE), 422);
        $this->assertApiError($api->getJson('/api/stats/products/movement?' . self::RANGE . '&product_ids=abc'), 422);

        $contacts = [];
        for ($i = 0; $i < 6; $i++) {
            $contacts[] = $this->createContact($this->store)->id;
        }
        $this->assertApiError($api->getJson('/api/stats/customers/compare?' . self::RANGE . '&contact_ids=' . implode(',', $contacts)), 422);

        // بلا توكن
        $this->withHeaders(['Authorization' => ''])->getJson('/api/stats/overview?' . self::RANGE)->assertStatus(401);
    }
}
