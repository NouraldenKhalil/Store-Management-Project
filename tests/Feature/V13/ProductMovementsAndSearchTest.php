<?php

namespace Tests\Feature\V13;

use App\Models\Contact;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Support\Facades\DB;

/**
 * §2.10 (بحث منتج عند زبون) · §2.11 (حركة المنتج).
 */
class ProductMovementsAndSearchTest extends V13TestCase
{
    private Store $store;
    private Product $product;
    private Product $other;
    private Contact $customer;
    private int $purchaseId;
    private int $saleId;
    private int $publicSaleId;
    private int $returnId;

    /**
     * المنتج: شراء 20 (08-01) · بيع 3 بحسم 30 لطارق (08-10) · بيع 1 لزبون عام (08-11) · مرتجع 1 من طارق (08-12).
     */
    private function seedHistory(): void
    {
        $this->store = $this->createStore();
        $this->product = $this->createProduct($this->store, ['name' => 'زيت زيتون بكر', 'quantity' => 0, 'cost_price' => 0]);
        $this->other = $this->createProduct($this->store, ['name' => 'سكر', 'quantity' => 50, 'cost_price' => 2]);
        $supplier = $this->createContact($this->store, 'مورد', ['name' => 'المورد']);
        $this->customer = $this->createContact($this->store, 'زبون', ['name' => 'طارق']);

        $this->purchaseId = $this->createBillViaApi($this->store, 'مورد', $supplier->id, [
            ['product_id' => $this->product->id, 'quantity' => 20, 'price' => 60],
        ], createdAt: '2026-08-01 08:00:00');

        $this->saleId = $this->createBillViaApi($this->store, 'زبون خاص', $this->customer->id, [
            ['product_id' => $this->product->id, 'quantity' => 3, 'price' => 100, 'discount' => 30],
            ['product_id' => $this->other->id, 'quantity' => 5, 'price' => 4],
        ], createdAt: '2026-08-10 10:00:00');

        $this->publicSaleId = $this->createBillViaApi($this->store, 'زبون عام', null, [
            ['product_id' => $this->product->id, 'quantity' => 1, 'price' => 100],
        ], paid: 1, createdAt: '2026-08-11 10:00:00');

        $this->returnId = $this->createReturnViaApi($this->store, $this->customer->id, [
            ['product_id' => $this->product->id, 'quantity' => 1, 'price' => 100],
        ], createdAt: '2026-08-12 10:00:00');
    }

    public function test_product_movements_list_summary_and_product_block(): void
    {
        $this->seedHistory();

        $response = $this->asStore($this->store)->getJson("/api/product/{$this->product->id}/movements")->assertOk();
        $data = $response->json('data');

        $this->assertSame($this->product->id, $data['product']['id']);
        $this->assertSame('زيت زيتون بكر', $data['product']['name']);
        $this->assertSame(17, $data['product']['quantity']);   // 20 − 3 − 1 + 1
        $this->assertMoney(60, $data['product']['cost_price']);
        $this->assertMoney(100, $data['product']['price']);
        $this->assertNotNull($data['product']['unit_name']);

        $this->assertSame(4, $data['summary']['sold_qty']);
        $this->assertSame(20, $data['summary']['purchased_qty']);
        $this->assertSame(1, $data['summary']['returned_qty']);
        $this->assertMoney(370, $data['summary']['sales_value']);
        $this->assertMoney(1200, $data['summary']['purchases_value']);

        $movements = $data['movements'];
        $this->assertCount(4, $movements);   // سطر "سكر" في نفس الفاتورة لا يظهر
        // created_at تنازلياً
        $this->assertSame(['مرتجع', 'مبيع', 'مبيع', 'شراء'], array_column($movements, 'type'));
        $this->assertSame(['in', 'out', 'out', 'in'], array_column($movements, 'stock_effect'));
        $this->assertSame(['return', 'bill', 'bill', 'bill'], array_column($movements, 'source'));
        $this->assertSame(
            [$this->returnId, $this->publicSaleId, $this->saleId, $this->purchaseId],
            array_column($movements, 'document_id')
        );

        $this->assertNull($movements[0]['bill_type']);
        $this->assertSame('طارق', $movements[0]['contact_name']);
        $this->assertSame('زبون عام', $movements[1]['contact_name']);
        $this->assertSame('زبون عام', $movements[1]['bill_type']);
        $this->assertSame('زبون خاص', $movements[2]['bill_type']);
        $this->assertSame(3, $movements[2]['quantity']);
        $this->assertMoney(30, $movements[2]['discount']);
        $this->assertMoney(270, $movements[2]['total']);
        $this->assertSame('2026-08-10 10:00:00', $movements[2]['created_at']);
        $this->assertSame('مورد', $movements[3]['bill_type']);
        $this->assertMoney(1200, $movements[3]['total']);
    }

    public function test_product_movements_date_filter(): void
    {
        $this->seedHistory();

        $data = $this->asStore($this->store)
            ->getJson("/api/product/{$this->product->id}/movements?created_at_from=2026-08-11 00:00:00&created_at_to=2026-08-11")
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $data['movements']);
        $this->assertSame($this->publicSaleId, $data['movements'][0]['document_id']);
        $this->assertSame(1, $data['summary']['sold_qty']);
        $this->assertSame(0, $data['summary']['purchased_qty']);
        $this->assertSame(0, $data['summary']['returned_qty']);
    }

    public function test_contact_product_search_returns_bill_and_return_lines_newest_first(): void
    {
        $this->seedHistory();

        $response = $this->asStore($this->store)
            ->getJson("/api/contact/{$this->customer->id}/product-search?keyword=" . urlencode('زيتون'))
            ->assertOk();

        $results = $response->json('data.results');
        $this->assertCount(2, $results);

        $this->assertSame('return', $results[0]['source']);
        $this->assertSame($this->returnId, $results[0]['document_id']);
        $this->assertNull($results[0]['bill_type']);
        $this->assertSame(1, $results[0]['quantity']);
        $this->assertMoney(0, $results[0]['discount']);
        $this->assertMoney(100, $results[0]['total']);

        $this->assertSame('bill', $results[1]['source']);
        $this->assertSame($this->saleId, $results[1]['document_id']);
        $this->assertSame('زبون خاص', $results[1]['bill_type']);
        $this->assertSame('2026-08-10 10:00:00', $results[1]['created_at']);
        $this->assertSame($this->product->id, $results[1]['product_id']);
        $this->assertSame('زيت زيتون بكر', $results[1]['product_name']);
        $this->assertNotNull($results[1]['unit_name']);
        $this->assertSame(3, $results[1]['quantity']);
        $this->assertMoney(100, $results[1]['price']);
        $this->assertMoney(30, $results[1]['discount']);
        $this->assertMoney(270, $results[1]['total']);

        // فاتورة الزبون العام وفاتورة المورد وسطر "سكر" ليست ضمن النتائج
        $this->assertSame(
            [['return', $this->returnId], ['bill', $this->saleId]],
            array_map(fn ($r) => [$r['source'], $r['document_id']], $results)
        );
    }

    public function test_contact_product_search_includes_soft_deleted_products_and_requires_keyword(): void
    {
        $this->seedHistory();

        DB::table('products')->where('id', $this->product->id)->update(['deleted_at' => now()]);

        $results = $this->asStore($this->store)
            ->getJson("/api/contact/{$this->customer->id}/product-search?keyword=" . urlencode('زيت'))
            ->assertOk()
            ->json('data.results');
        $this->assertCount(2, $results);

        $none = $this->asStore($this->store)
            ->getJson("/api/contact/{$this->customer->id}/product-search?keyword=" . urlencode('غير موجود'))
            ->assertOk()
            ->json('data.results');
        $this->assertSame([], $none);

        // % لا يعمل كحرف بدل
        $literal = $this->asStore($this->store)
            ->getJson("/api/contact/{$this->customer->id}/product-search?keyword=" . urlencode('%'))
            ->assertOk()
            ->json('data.results');
        $this->assertSame([], $literal);

        $this->assertApiError(
            $this->asStore($this->store)->getJson("/api/contact/{$this->customer->id}/product-search"),
            422
        );
    }
}
