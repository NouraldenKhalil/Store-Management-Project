<?php

namespace Tests\Feature\V13;

use App\Models\BillReturn;
use App\Models\BillReturnItem;
use Illuminate\Support\Facades\DB;

/**
 * §2.4 · §2.5 · §3.6 — المرتجع المستقل (للزبائن فقط، دائماً على الرصيد).
 */
class StandaloneReturnTest extends V13TestCase
{
    public function test_standalone_return_increases_stock_and_balance_and_snapshots_cost(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 5, 'cost_price' => 40]);
        $customer = $this->createContact($store, 'زبون', ['debts_value' => -500]);

        $response = $this->asStore($store)->postJson('/api/bill-return/store', [
            'contact_id' => $customer->id,
            'created_at' => '2026-09-12 10:00:00',
            'note' => 'بضاعة تالفة',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'price' => 100],
                // نفس المنتج على سطرين: يتراكم المخزون
                ['product_id' => $product->id, 'quantity' => 1, 'price' => 100],
            ],
        ]);
        $response->assertStatus(201)->assertJson(['success' => true, 'message' => 'تم تسجيل المرتجع بنجاح']);

        $return = DB::table('bill_returns')->first();
        $this->assertNull($return->bill_id);
        $this->assertSame($customer->id, (int) $return->contact_id);
        $this->assertSame('رصيد', $return->refund_method);
        $this->assertMoney(300, $return->total_value);
        $this->assertSame('بضاعة تالفة', $return->note);

        // stock += qty · debts_value += total (ينقص ما عليه)
        $this->assertSame(8, $this->stock($product->id));
        $this->assertMoney(-200, $this->balance($customer->id));

        $items = DB::table('bill_return_items')->where('bill_return_id', $return->id)->orderBy('id')->get();
        $this->assertCount(2, $items);
        foreach ($items as $item) {
            $this->assertMoney(40, $item->cost);
        }

        // المرتجع على الرصيد لا يمسّ الصندوق ولا ينشئ دفعة
        $this->assertSame(0, DB::table('payments')->count());

        // §2.5: show و index بالشكل الموحّد
        $show = $this->asStore($store)->getJson("/api/bill-return/{$return->id}")->assertOk();
        $show->assertJsonPath('data.return.id', $return->id)
            ->assertJsonPath('data.return.bill_id', null)
            ->assertJsonPath('data.return.contact_id', $customer->id)
            ->assertJsonPath('data.return.contact.id', $customer->id)
            ->assertJsonPath('data.return.refund_method', 'رصيد')
            ->assertJsonPath('data.return.note', 'بضاعة تالفة')
            ->assertJsonPath('data.return.created_at', '2026-09-12 10:00:00')
            ->assertJsonPath('data.return.items.0.product_id', $product->id)
            ->assertJsonPath('data.return.items.0.quantity', 2)
            ->assertJsonPath('data.return.items.0.product.id', $product->id)
            ->assertJsonPath('data.return.items.0.product.name', $product->name)
            ->assertJsonStructure(['data' => ['return' => ['items' => [['id', 'product_id', 'quantity', 'price', 'cost', 'product' => ['id', 'name', 'unit' => ['name']]]]]]]);
        $this->assertMoney(300, $show->json('data.return.total_value'));
        $this->assertMoney(40, $show->json('data.return.items.0.cost'));

        $index = $this->asStore($store)->getJson("/api/bill-return?contact_id={$customer->id}")->assertOk();
        $this->assertCount(1, $index->json('data.returns'));
        $this->assertSame($return->id, $index->json('data.returns.0.id'));
    }

    public function test_customer_and_supplier_contact_is_allowed(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 5]);
        $both = $this->createContact($store, 'زبون ومورد');

        $this->createReturnViaApi($store, $both->id, [
            ['product_id' => $product->id, 'quantity' => 4, 'price' => 10],
        ]);

        $this->assertSame(4, $this->stock($product->id));
        $this->assertMoney(40, $this->balance($both->id));
    }

    public function test_supplier_only_contact_is_rejected_with_422(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 5]);
        $supplier = $this->createContact($store, 'مورد');

        $response = $this->asStore($store)->postJson('/api/bill-return/store', [
            'contact_id' => $supplier->id,
            'created_at' => '2026-09-12 10:00:00',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => 10]],
        ]);

        $this->assertApiError($response, 422, 'المرتجع متاح للزبائن فقط');
        $this->assertSame(0, DB::table('bill_returns')->count());
        $this->assertSame(0, DB::table('bill_return_items')->count());
        $this->assertSame(5, $this->stock($product->id));
        $this->assertMoney(0, $this->balance($supplier->id));
    }

    public function test_contact_is_required(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 5]);

        $response = $this->asStore($store)->postJson('/api/bill-return/store', [
            'created_at' => '2026-09-12 10:00:00',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => 10]],
        ]);

        $this->assertApiError($response, 422);
        $this->assertSame(0, DB::table('bill_returns')->count());
    }

    public function test_deleting_standalone_return_reverses_stock_and_balance(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 5, 'cost_price' => 40]);
        $customer = $this->createContact($store, 'زبون', ['debts_value' => -500]);

        $returnId = $this->createReturnViaApi($store, $customer->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 100],
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 100],
        ]);
        $this->assertSame(8, $this->stock($product->id));

        $this->asStore($store)->deleteJson("/api/bill-return/{$returnId}")
            ->assertOk()
            ->assertJson(['success' => true, 'message' => 'تم حذف المرتجع بنجاح']);

        $this->assertSame(5, $this->stock($product->id));
        $this->assertMoney(-500, $this->balance($customer->id));
        $this->assertSame(0, DB::table('bill_returns')->count());
        $this->assertSame(0, DB::table('bill_return_items')->count());
    }

    public function test_deleting_return_is_rejected_when_stock_would_go_negative(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 40]);
        $customer = $this->createContact($store, 'زبون');

        $returnId = $this->createReturnViaApi($store, $customer->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 100],
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 100],
        ]);
        $this->assertSame(3, $this->stock($product->id));

        // بيع 2 → المخزون 1 < 3 (مجموع سطري المنتج)
        $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 100],
        ]);
        $this->assertSame(1, $this->stock($product->id));
        $this->assertMoney(100, $this->balance($customer->id));

        $response = $this->asStore($store)->deleteJson("/api/bill-return/{$returnId}");

        $this->assertApiError($response, 422);
        $this->assertSame(1, DB::table('bill_returns')->count());
        $this->assertSame(1, $this->stock($product->id));
        $this->assertMoney(100, $this->balance($customer->id));
    }

    public function test_deleting_legacy_bill_linked_return_keeps_old_reversal_logic(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10, 'cost_price' => 20]);
        $customer = $this->createContact($store, 'زبون');

        $billId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 4, 'price' => 50],
        ]);
        $this->assertMoney(-200, $this->balance($customer->id));

        // مرتجع قديم (قبل 1.3.0) مربوط بالفاتورة على الرصيد، مع أثره المطبَّق يدوياً:
        // زبون خاص: stock += qty · debts_value += total
        $legacy = BillReturn::create([
            'bill_id' => $billId,
            'contact_id' => $customer->id,
            'total_value' => 100,
            'refund_method' => 'رصيد',
            'created_at' => '2026-09-11 10:00:00',
            'store_id' => $store->id,
        ]);
        BillReturnItem::create([
            'bill_return_id' => $legacy->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'price' => 50,
            'created_at' => '2026-09-11 10:00:00',
            'store_id' => $store->id,
        ]);
        DB::table('products')->where('id', $product->id)->increment('quantity', 2);
        DB::table('contacts')->where('id', $customer->id)->increment('debts_value', 100);
        $this->assertSame(8, $this->stock($product->id));
        $this->assertMoney(-100, $this->balance($customer->id));

        $this->asStore($store)->deleteJson("/api/bill-return/{$legacy->id}")->assertOk();

        $this->assertSame(6, $this->stock($product->id));
        $this->assertMoney(-200, $this->balance($customer->id));
        $this->assertSame(0, DB::table('bill_returns')->count());
    }

    public function test_standalone_return_does_not_touch_cash_box(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 1]);
        $customer = $this->createContact($store, 'زبون');

        $this->createReturnViaApi($store, $customer->id, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 250],
        ], createdAt: '2026-09-12 10:00:00');

        $cash = $this->asStore($store)->getJson('/api/cash-box?created_at_from=2026-09-01 00:00:00&created_at_to=2026-09-30 23:59:59')
            ->assertOk();
        $this->assertMoney(0, $cash->json('data.balance'));
        $this->assertMoney(0, $cash->json('data.period.cash_out'));
        $this->assertSame([], $cash->json('data.transactions'));
    }
}
