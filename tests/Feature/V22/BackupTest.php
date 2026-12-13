<?php

namespace Tests\Feature\V22;

use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Tests\Feature\V13\V13TestCase;

/**
 * النسخة الاحتياطية الكاملة GET /api/backup (قراءة فقط).
 */
class BackupTest extends V13TestCase
{
    private const TABLES = [
        'categories',
        'units',
        'products',
        'contacts',
        'opening_balances',
        'bills',
        'bill_items',
        'payments',
        'bill_returns',
        'bill_return_items',
        'expenses',
        'cash_box_closings',
        'stock_adjustments',
        'discount_tiers',
        'discount_tier_rules',
    ];

    /**
     * يملأ متجراً ببيانات في كل الجداول عبر الـ API.
     *
     * @return array{product:int, customer:int, bill:int, return:int}
     */
    private function seedStore(Store $store): array
    {
        $product = $this->createProduct($store, ['quantity' => 50]);
        $customer = $this->createContact($store, 'زبون');

        $this->asStore($store)->postJson('/api/opening-balance/store', [
            'contact_id' => $customer->id,
            'value' => -100,
            'created_at' => '2026-09-01 09:00:00',
        ])->assertStatus(201);

        $billId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 100],
        ], paid: 1);

        $this->asStore($store)->postJson('/api/payment/store', [
            'contact_id' => $customer->id,
            'value' => 30,
            'direction' => 'قبض',
            'created_at' => '2026-09-10 12:00:00',
        ])->assertStatus(201);

        $returnId = $this->createReturnViaApi($store, $customer->id, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 100],
        ]);

        $this->asStore($store)->postJson('/api/expense/store', [
            'value' => 40,
            'note' => 'كهرباء',
            'created_at' => '2026-09-10 10:00:00',
        ])->assertStatus(201);

        $this->asStore($store)->postJson('/api/cash-box/closings', ['name' => 'إغلاق'])->assertSuccessful();

        $this->asStore($store)->postJson('/api/discount-tier/store', [
            'name' => 'موزع',
            'default_percent' => 10,
            'rules' => [['category_id' => DB::table('products')->where('id', $product->id)->value('category_id'), 'percent' => 15]],
        ])->assertStatus(201);

        $this->asStore($store)->postJson('/api/product/stock-count', [
            'items' => [['id' => $product->id, 'quantity' => 40]],
        ])->assertOk();

        return ['product' => $product->id, 'customer' => $customer->id, 'bill' => $billId, 'return' => $returnId];
    }

    public function test_requires_authentication(): void
    {
        $this->withHeaders(['Accept' => 'application/json'])->getJson('/api/backup')->assertStatus(401);
    }

    public function test_contains_every_table_with_counts_matching_rows(): void
    {
        $store = $this->createStore();
        $this->seedStore($store);

        $response = $this->asStore($store)->getJson('/api/backup')->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonStructure(['data' => ['format_version', 'generated_at', 'store', 'counts', 'tables']]);

        $data = $response->json('data');
        $this->assertSame(1, $data['format_version']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $data['generated_at']);

        $this->assertEqualsCanonicalizing(self::TABLES, array_keys($data['tables']));
        $this->assertEqualsCanonicalizing(self::TABLES, array_keys($data['counts']));

        foreach (self::TABLES as $table) {
            $this->assertSame(count($data['tables'][$table]), $data['counts'][$table], $table);
            $this->assertGreaterThan(0, $data['counts'][$table], "{$table} should have rows");
            $this->assertSame(
                DB::table($table)->count(),
                $data['counts'][$table],
                "{$table} should match the DB (single store)"
            );
        }

        // صفوف خام: كل أعمدة الجدول موجودة
        $bill = $data['tables']['bills'][0];
        $this->assertEqualsCanonicalizing(
            array_keys((array) DB::table('bills')->first()),
            array_keys($bill)
        );
    }

    public function test_includes_soft_deleted_rows(): void
    {
        $store = $this->createStore();
        $kept = $this->createProduct($store);
        $deleted = $this->createProduct($store);
        $deleted->delete();
        $this->assertNotNull(DB::table('products')->where('id', $deleted->id)->value('deleted_at'));

        $products = collect($this->asStore($store)->getJson('/api/backup')->assertOk()->json('data.tables.products'))
            ->keyBy('id');

        $this->assertTrue($products->has($kept->id));
        $this->assertTrue($products->has($deleted->id));
        $this->assertNotNull($products[$deleted->id]['deleted_at']);
        $this->assertNull($products[$kept->id]['deleted_at']);
    }

    public function test_never_contains_another_stores_rows(): void
    {
        $a = $this->createStore();
        $b = $this->createStore();
        $this->seedStore($a);
        $idsB = $this->seedStore($b);

        $data = $this->asStore($a)->getJson('/api/backup')->assertOk()->json('data');

        $this->assertSame($a->id, $data['store']['id']);

        foreach (self::TABLES as $table) {
            $rows = $data['tables'][$table];
            $this->assertNotEmpty($rows, $table);
            foreach ($rows as $row) {
                if (array_key_exists('store_id', $row)) {
                    $this->assertSame($a->id, (int) $row['store_id'], "{$table} leaked a row of another store");
                }
            }
        }

        $this->assertNotContains($idsB['product'], array_column($data['tables']['products'], 'id'));
        $this->assertNotContains($idsB['bill'], array_column($data['tables']['bills'], 'id'));
        $this->assertNotContains($idsB['bill'], array_column($data['tables']['bill_items'], 'bill_id'));
        $this->assertNotContains($idsB['return'], array_column($data['tables']['bill_return_items'], 'bill_return_id'));
    }

    public function test_bill_items_only_for_this_stores_bills(): void
    {
        $a = $this->createStore();
        $b = $this->createStore();
        $this->seedStore($a);
        $this->seedStore($b);

        $data = $this->asStore($a)->getJson('/api/backup')->assertOk()->json('data');

        $billIds = array_map('intval', array_column($data['tables']['bills'], 'id'));
        $expectedItems = DB::table('bill_items')->whereIn('bill_id', $billIds)->orderBy('id')->pluck('id')
            ->map(fn ($id) => (int) $id)->all();

        $this->assertNotEmpty($expectedItems);
        $this->assertSame($expectedItems, array_map('intval', array_column($data['tables']['bill_items'], 'id')));
        foreach ($data['tables']['bill_items'] as $item) {
            $this->assertContains((int) $item['bill_id'], $billIds);
        }

        $returnIds = array_map('intval', array_column($data['tables']['bill_returns'], 'id'));
        foreach ($data['tables']['bill_return_items'] as $item) {
            $this->assertContains((int) $item['bill_return_id'], $returnIds);
        }
        $this->assertLessThan(DB::table('bill_items')->count(), count($data['tables']['bill_items']));
    }

    public function test_store_profile_has_no_secret_columns(): void
    {
        $store = $this->createStore();
        DB::table('stores')->where('id', $store->id)->update([
            'business_name' => 'محل الأمل',
            'business_phone' => '0911111111',
            'business_address' => 'حلب',
            'logo' => 'store/logo.png',
        ]);

        $profile = $this->asStore($store)->getJson('/api/backup')->assertOk()->json('data.store');

        $this->assertSame($store->id, $profile['id']);
        $this->assertSame($store->name, $profile['name']);
        $this->assertSame('محل الأمل', $profile['business_name']);
        $this->assertSame('0911111111', $profile['business_phone']);
        $this->assertSame('حلب', $profile['business_address']);
        $this->assertStringEndsWith('media/store/logo.png', $profile['logo']);
        $this->assertStringStartsWith('http', $profile['logo']);

        foreach (array_keys($profile) as $key) {
            $this->assertDoesNotMatchRegularExpression('/password|token|secret|hash|remember/i', $key);
        }
        $this->assertStringNotContainsString(
            (string) DB::table('stores')->where('id', $store->id)->value('password'),
            json_encode($profile, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }
}
