<?php

namespace Tests\Feature\V13;

use App\Models\Expense;
use App\Models\OpeningBalance;
use Illuminate\Support\Facades\DB;

/**
 * §0.4 · §3.9 — عزل المتاجر: متجر B لا يرى ولا يعدّل بيانات متجر A.
 */
class TenantIsolationTest extends V13TestCase
{
    /**
     * @return array{0:\App\Models\Store,1:\App\Models\Store,2:array<string,int>}
     */
    private function twoStores(): array
    {
        $a = $this->createStore('متجر أ');
        $b = $this->createStore('متجر ب');

        $productA = $this->createProduct($a, ['name' => 'منتج أ', 'quantity' => 10, 'cost_price' => 5]);
        $customerA = $this->createContact($a, 'زبون', ['name' => 'زبون أ', 'phone_number' => '0999999999']);

        $billA = $this->createBillViaApi($a, 'زبون خاص', $customerA->id, [
            ['product_id' => $productA->id, 'quantity' => 2, 'price' => 20],
        ]);
        $returnA = $this->createReturnViaApi($a, $customerA->id, [
            ['product_id' => $productA->id, 'quantity' => 1, 'price' => 20],
        ]);
        $openingA = OpeningBalance::create([
            'contact_id' => $customerA->id,
            'value' => -100,
            'created_at' => '2026-01-01 00:00:00',
            'store_id' => $a->id,
        ]);
        DB::table('contacts')->where('id', $customerA->id)->increment('debts_value', -100);
        $expenseA = Expense::create([
            'value' => 30,
            'kind' => 'مصروف',
            'created_at' => '2026-09-10 10:00:00',
            'store_id' => $a->id,
        ]);

        return [$a, $b, [
            'product' => $productA->id,
            'contact' => $customerA->id,
            'bill' => $billA,
            'return' => $returnA,
            'opening' => $openingA->id,
            'expense' => $expenseA->id,
        ]];
    }

    public function test_store_b_gets_404_on_store_a_documents_even_right_after_store_a_request(): void
    {
        [$a, $b, $ids] = $this->twoStores();

        // A sees its own bill, then B asks for the same id in the same process
        $this->asStore($a)->getJson("/api/bill/{$ids['bill']}")->assertOk();
        $this->assertApiError($this->asStore($b)->getJson("/api/bill/{$ids['bill']}"), 404);
        $this->asStore($a)->getJson("/api/bill/{$ids['bill']}")->assertOk();

        $this->assertApiError($this->asStore($b)->getJson("/api/contact/{$ids['contact']}"), 404);
        $this->assertApiError($this->asStore($b)->getJson("/api/product/{$ids['product']}"), 404);
        $this->assertApiError($this->asStore($b)->getJson("/api/bill-return/{$ids['return']}"), 404);
        $this->assertApiError($this->asStore($b)->getJson("/api/product/{$ids['product']}/movements"), 404);
        $this->assertApiError(
            $this->asStore($b)->getJson("/api/contact/{$ids['contact']}/product-search?keyword=" . urlencode('منتج')),
            404
        );
    }

    public function test_store_b_cannot_modify_or_delete_store_a_documents(): void
    {
        [$a, $b, $ids] = $this->twoStores();
        $stockBefore = $this->stock($ids['product']);
        $balanceBefore = $this->balance($ids['contact']);

        $this->assertApiError($this->asStore($b)->deleteJson("/api/bill/{$ids['bill']}", ['money_recovery' => 1]), 404);
        $this->assertApiError($this->asStore($b)->postJson("/api/bill/{$ids['bill']}", [
            'created_at' => '2026-09-10 10:00:00',
            'items' => [['product_id' => $ids['product'], 'quantity' => 1, 'price' => 1]],
        ]), 404);
        $this->assertApiError($this->asStore($b)->postJson("/api/bill/{$ids['bill']}/note", ['note' => 'x']), 404);
        $this->assertApiError($this->asStore($b)->deleteJson("/api/contact/{$ids['contact']}"), 404);
        $this->assertApiError($this->asStore($b)->postJson("/api/contact/{$ids['contact']}", ['name' => 'مخترق']), 404);
        $this->assertApiError($this->asStore($b)->deleteJson("/api/bill-return/{$ids['return']}"), 404);
        $this->assertApiError($this->asStore($b)->deleteJson("/api/opening-balance/{$ids['opening']}"), 404);
        $this->assertApiError($this->asStore($b)->postJson("/api/expense/{$ids['expense']}", [
            'value' => 1, 'created_at' => '2026-09-10 10:00:00',
        ]), 404);
        $this->assertApiError($this->asStore($b)->deleteJson("/api/expense/{$ids['expense']}"), 404);
        $this->assertApiError($this->asStore($b)->deleteJson("/api/product/{$ids['product']}"), 404);

        // لا شيء تغيّر عند A
        $this->assertNotNull($this->bill($ids['bill']));
        $this->assertNull($this->bill($ids['bill'])->note);
        $this->assertSame(1, DB::table('bill_items')->where('bill_id', $ids['bill'])->count());
        $this->assertNull(DB::table('contacts')->where('id', $ids['contact'])->value('deleted_at'));
        $this->assertSame('زبون أ', DB::table('contacts')->where('id', $ids['contact'])->value('name'));
        $this->assertNull(DB::table('products')->where('id', $ids['product'])->value('deleted_at'));
        $this->assertSame(1, DB::table('bill_returns')->where('id', $ids['return'])->count());
        $this->assertSame(1, DB::table('opening_balances')->where('id', $ids['opening'])->count());
        $this->assertMoney(30, DB::table('expenses')->where('id', $ids['expense'])->value('value'));
        $this->assertSame($stockBefore, $this->stock($ids['product']));
        $this->assertMoney($balanceBefore, $this->balance($ids['contact']));
    }

    public function test_store_b_cannot_reference_store_a_product_or_contact(): void
    {
        [$a, $b, $ids] = $this->twoStores();
        $productB = $this->createProduct($b, ['quantity' => 10]);
        $customerB = $this->createContact($b, 'زبون');
        $stockBefore = $this->stock($ids['product']);
        $balanceBefore = $this->balance($ids['contact']);

        // فاتورة B بمنتج A
        $this->assertApiError($this->asStore($b)->postJson('/api/bill/store', [
            'type' => 'زبون خاص',
            'contact_id' => $customerB->id,
            'paid' => 0,
            'created_at' => '2026-09-10 10:00:00',
            'items' => [['product_id' => $ids['product'], 'quantity' => 1, 'price' => 10]],
        ]), 422);
        // فاتورة مورد/زبون عام لا تتحقق من المخزون — يجب أن ترفض منتج A أيضاً
        $this->assertApiError($this->asStore($b)->postJson('/api/bill/store', [
            'type' => 'زبون عام',
            'paid' => 1,
            'created_at' => '2026-09-10 10:00:00',
            'items' => [['product_id' => $ids['product'], 'quantity' => 1, 'price' => 10]],
        ]), 422);
        // فاتورة B لجهة اتصال A
        $this->assertApiError($this->asStore($b)->postJson('/api/bill/store', [
            'type' => 'زبون خاص',
            'contact_id' => $ids['contact'],
            'paid' => 0,
            'created_at' => '2026-09-10 10:00:00',
            'items' => [['product_id' => $productB->id, 'quantity' => 1, 'price' => 10]],
        ]), 422);
        $this->assertSame(0, DB::table('bills')->where('store_id', $b->id)->count());

        // تعديل فاتورة B نفسها بإضافة منتج A
        $billB = $this->createBillViaApi($b, 'زبون خاص', $customerB->id, [
            ['product_id' => $productB->id, 'quantity' => 1, 'price' => 10],
        ]);
        $this->assertApiError($this->asStore($b)->postJson("/api/bill/{$billB}", [
            'created_at' => '2026-09-10 10:00:00',
            'items' => [['product_id' => $ids['product'], 'quantity' => 1, 'price' => 10]],
        ]), 422);

        // مرتجع/رصيد سابق/دفعة لجهة اتصال A أو بمنتج A
        $this->assertApiError($this->asStore($b)->postJson('/api/bill-return/store', [
            'contact_id' => $ids['contact'],
            'created_at' => '2026-09-10 10:00:00',
            'items' => [['product_id' => $productB->id, 'quantity' => 1, 'price' => 10]],
        ]), 422);
        $this->assertApiError($this->asStore($b)->postJson('/api/bill-return/store', [
            'contact_id' => $customerB->id,
            'created_at' => '2026-09-10 10:00:00',
            'items' => [['product_id' => $ids['product'], 'quantity' => 1, 'price' => 10]],
        ]), 422);
        $this->assertApiError($this->asStore($b)->postJson('/api/opening-balance/store', [
            'contact_id' => $ids['contact'],
            'value' => 1000,
            'created_at' => '2026-09-10 10:00:00',
        ]), 422);
        $this->assertApiError($this->asStore($b)->postJson('/api/payment/store', [
            'contact_id' => $ids['contact'],
            'value' => 1000,
            'direction' => 'قبض',
            'created_at' => '2026-09-10 10:00:00',
        ]), 422);

        $this->assertSame($stockBefore, $this->stock($ids['product']));
        $this->assertMoney($balanceBefore, $this->balance($ids['contact']));
        $this->assertSame(0, DB::table('bill_returns')->where('store_id', $b->id)->count());
        $this->assertSame(0, DB::table('payments')->where('store_id', $b->id)->count());
    }

    public function test_lists_only_contain_the_current_store_rows(): void
    {
        [$a, $b, $ids] = $this->twoStores();

        $this->assertSame([], $this->asStore($b)->getJson('/api/bill')->assertOk()->json('data.bills'));
        $this->assertSame([], $this->asStore($b)->getJson('/api/contact')->assertOk()->json('data.contacts'));
        $this->assertSame([], $this->asStore($b)->getJson('/api/product')->assertOk()->json('data.products'));
        $this->assertSame([], $this->asStore($b)->getJson('/api/bill-return')->assertOk()->json('data.returns'));
        $this->assertSame([], $this->asStore($b)->getJson('/api/opening-balance')->assertOk()->json('data.opening_balances'));
        $this->assertSame([], $this->asStore($b)->getJson('/api/expense')->assertOk()->json('data.expenses'));

        // A still sees its own rows
        $this->assertCount(1, $this->asStore($a)->getJson('/api/bill')->assertOk()->json('data.bills'));
        $this->assertCount(1, $this->asStore($a)->getJson('/api/opening-balance')->assertOk()->json('data.opening_balances'));

        // filtering B's list by A's contact id is rejected
        $this->assertApiError($this->asStore($b)->getJson("/api/opening-balance?contact_id={$ids['contact']}"), 422);
        $this->assertApiError($this->asStore($b)->getJson("/api/bill-return?contact_id={$ids['contact']}"), 422);
    }

    public function test_phone_number_and_name_are_unique_per_store_only(): void
    {
        [$a, $b, $ids] = $this->twoStores();

        // نفس الاسم ونفس الرقم الموجودين عند A مقبولان عند B
        $this->asStore($b)->postJson('/api/contact/store', [
            'name' => 'زبون أ',
            'address' => 'دمشق',
            'phone_number' => '0999999999',
            'type' => 'زبون',
        ])->assertStatus(201);

        // لكن ليس مرتين داخل نفس المتجر
        $this->assertApiError($this->asStore($b)->postJson('/api/contact/store', [
            'name' => 'اسم آخر',
            'address' => 'دمشق',
            'phone_number' => '0999999999',
            'type' => 'زبون',
        ]), 422);
    }

    public function test_expired_store_is_still_blocked_after_middleware_reordering(): void
    {
        [$a, $b, $ids] = $this->twoStores();
        $this->asStore($a);   // التوكن يُصدر قبل انتهاء الاشتراك
        DB::table('stores')->where('id', $a->id)->update(['expire_date' => now()->subDay()]);

        $this->assertApiError($this->getJson('/api/bill'), 403);
        $this->assertApiError($this->getJson("/api/bill/{$ids['bill']}"), 403);
    }

    public function test_unauthenticated_requests_get_401_whether_or_not_the_id_exists(): void
    {
        [$a, $b, $ids] = $this->twoStores();
        $missing = $ids['bill'] + 1000;

        $this->flushHeaders()->withHeaders(['Accept' => 'application/json']);
        $this->getJson("/api/bill/{$ids['bill']}")->assertStatus(401);
        $this->getJson("/api/bill/{$missing}")->assertStatus(401);
        $this->getJson("/api/contact/{$ids['contact']}")->assertStatus(401);
        $this->getJson('/api/contact/999999')->assertStatus(401);
    }
}
