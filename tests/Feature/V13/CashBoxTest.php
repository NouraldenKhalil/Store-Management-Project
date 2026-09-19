<?php

namespace Tests\Feature\V13;

use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * §2.6 · §2.7 · §3.8 — المصاريف والسحب والصندوق.
 */
class CashBoxTest extends V13TestCase
{
    public function test_expense_defaults_to_expense_kind_and_withdrawal_is_stored_as_withdrawal(): void
    {
        $store = $this->createStore();

        $this->asStore($store)->postJson('/api/expense/store', [
            'value' => 100,
            'note' => 'كهرباء',
            'created_at' => '2026-09-10 10:00:00',
        ])->assertStatus(201)->assertJson(['message' => 'تم إضافة المصروف بنجاح']);

        $this->asStore($store)->postJson('/api/expense/store', [
            'value' => 50,
            'kind' => 'سحب',
            'created_at' => '2026-09-10 11:00:00',
        ])->assertStatus(201)->assertJson(['message' => 'تم تسجيل السحب بنجاح']);

        $kinds = DB::table('expenses')->orderBy('id')->pluck('kind')->all();
        $this->assertSame(['مصروف', 'سحب'], $kinds);

        $this->assertApiError($this->asStore($store)->postJson('/api/expense/store', [
            'value' => 10,
            'kind' => 'راتب',
            'created_at' => '2026-09-10 11:00:00',
        ]), 422);

        $all = $this->asStore($store)->getJson('/api/expense')->assertOk();
        $this->assertCount(2, $all->json('data.expenses'));
        $this->assertEqualsCanonicalizing(['مصروف', 'سحب'], array_column($all->json('data.expenses'), 'kind'));

        $withdrawals = $this->asStore($store)->getJson('/api/expense?kind=سحب')->assertOk();
        $this->assertCount(1, $withdrawals->json('data.expenses'));
        $this->assertSame('سحب', $withdrawals->json('data.expenses.0.kind'));
        $this->assertMoney(50, $withdrawals->json('data.expenses.0.value'));
    }

    public function test_expense_update_changes_value_note_and_date_but_never_kind(): void
    {
        $store = $this->createStore();

        $this->asStore($store)->postJson('/api/expense/store', [
            'value' => 50,
            'kind' => 'سحب',
            'note' => 'قبل',
            'created_at' => '2026-09-10 11:00:00',
        ])->assertStatus(201);
        $id = (int) DB::table('expenses')->value('id');

        $this->asStore($store)->postJson("/api/expense/{$id}", [
            'value' => 75.5,
            'note' => 'بعد',
            'created_at' => '2026-09-11 09:15:00',
            'kind' => 'مصروف',
        ])->assertOk()->assertJson(['success' => true, 'message' => 'تم تعديل الحركة بنجاح']);

        $expense = DB::table('expenses')->where('id', $id)->first();
        $this->assertMoney(75.5, $expense->value);
        $this->assertSame('بعد', $expense->note);
        $this->assertSame('2026-09-11 09:15:00', (string) $expense->created_at);
        $this->assertSame('سحب', $expense->kind);

        foreach ([0, -5] as $invalid) {
            $this->assertApiError($this->asStore($store)->postJson("/api/expense/{$id}", [
                'value' => $invalid,
                'created_at' => '2026-09-11 09:15:00',
            ]), 422);
        }
        $this->assertMoney(75.5, DB::table('expenses')->where('id', $id)->value('value'));
    }

    public function test_cash_box_opening_balance_expenses_withdrawals_and_net(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 100]);
        $customer = $this->createContact($store, 'زبون');

        // قبل الفترة: قبض 200 ومصروف 30 → الرصيد الافتتاحي 170
        Payment::create([
            'contact_id' => $customer->id,
            'value' => 200,
            'direction' => 'قبض',
            'created_at' => '2026-09-02 10:00:00',
            'store_id' => $store->id,
        ]);
        $this->asStore($store)->postJson('/api/expense/store', [
            'value' => 30,
            'created_at' => '2026-09-01 10:00:00',
        ])->assertStatus(201);

        // داخل الفترة
        $this->createBillViaApi($store, 'زبون عام', null, [
            ['product_id' => $product->id, 'quantity' => 5, 'price' => 110, 'discount' => 50],
        ], paid: 1, createdAt: '2026-09-10 09:00:00');                   // cash_in 500
        $this->asStore($store)->postJson('/api/expense/store', [
            'value' => 100,
            'note' => 'إيجار',
            'created_at' => '2026-09-10 10:00:00',
        ])->assertStatus(201);                                              // expenses 100
        $this->asStore($store)->postJson('/api/expense/store', [
            'value' => 60,
            'kind' => 'سحب',
            'created_at' => '2026-09-10 11:00:00',
        ])->assertStatus(201);                                              // withdrawals 60
        Payment::create([
            'contact_id' => $customer->id,
            'value' => 40,
            'direction' => 'دفع',
            'created_at' => '2026-09-10 12:00:00',
            'store_id' => $store->id,
        ]);                                                                 // cash_out 40

        // بعد الفترة: لا يدخل
        $this->asStore($store)->postJson('/api/expense/store', [
            'value' => 999,
            'created_at' => '2026-10-01 10:00:00',
        ])->assertStatus(201);

        // متجر آخر: لا يدخل
        $other = $this->createStore();
        $this->asStore($other)->postJson('/api/expense/store', [
            'value' => 7777,
            'created_at' => '2026-09-10 10:00:00',
        ])->assertStatus(201);

        $response = $this->asStore($store)
            ->getJson('/api/cash-box?created_at_from=2026-09-05 00:00:00&created_at_to=2026-09-30 23:59:59')
            ->assertOk();

        $data = $response->json('data');
        $this->assertMoney(170, $data['opening_balance']);
        $this->assertMoney(500, $data['period']['cash_in']);
        $this->assertMoney(40, $data['period']['cash_out']);
        $this->assertMoney(100, $data['period']['expenses_total']);
        $this->assertMoney(60, $data['period']['withdrawals_total']);
        // net = 500 − 40 − 100 − 60
        $this->assertMoney(300, $data['period']['net']);
        $this->assertMoney(470, $data['balance']);
        $this->assertMoney(500, $data['period']['sales_total']);

        $expenseRows = array_values(array_filter($data['transactions'], fn ($t) => $t['reference_type'] === 'expense'));
        $this->assertCount(2, $expenseRows);
        $byType = array_column($expenseRows, null, 'type');
        $this->assertArrayHasKey('مصروف', $byType);
        $this->assertArrayHasKey('سحب', $byType);
        $this->assertSame('out', $byType['سحب']['sign']);
        $this->assertMoney(60, $byType['سحب']['value']);
        $this->assertSame((int) DB::table('expenses')->where('kind', 'سحب')->value('id'), $byType['سحب']['id']);
        $this->assertSame('إيجار', $byType['مصروف']['description']);
        $this->assertCount(4, $data['transactions']);   // فاتورة + مصروف + سحب + دفعة

        // editing the withdrawal changes withdrawals_total, not expenses_total
        $withdrawalId = (int) DB::table('expenses')->where('kind', 'سحب')->value('id');
        $this->asStore($store)->postJson("/api/expense/{$withdrawalId}", [
            'value' => 80,
            'created_at' => '2026-09-10 11:00:00',
        ])->assertOk();

        $after = $this->asStore($store)
            ->getJson('/api/cash-box?created_at_from=2026-09-05 00:00:00&created_at_to=2026-09-30 23:59:59')
            ->assertOk()
            ->json('data');
        $this->assertMoney(80, $after['period']['withdrawals_total']);
        $this->assertMoney(100, $after['period']['expenses_total']);
        $this->assertMoney(280, $after['period']['net']);
        $this->assertMoney(450, $after['balance']);

        // deleting the withdrawal
        $this->asStore($store)->deleteJson("/api/expense/{$withdrawalId}")
            ->assertOk()
            ->assertJson(['message' => 'تم حذف السحب بنجاح']);
        $this->assertSame(0, DB::table('expenses')->where('kind', 'سحب')->count());
    }

    public function test_legacy_cash_returns_still_count_and_balance_returns_do_not(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 100]);
        $supplier = $this->createContact($store, 'مورد');
        $customer = $this->createContact($store, 'زبون');

        $saleId = $this->createBillViaApi($store, 'زبون عام', null, [
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 10],
        ], paid: 1, createdAt: '2026-09-10 09:00:00');                        // cash_in 100
        $purchaseId = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 5],
        ], createdAt: '2026-09-10 09:30:00');

        // مرتجعات قديمة (قبل 1.3.0) مربوطة بفواتير
        $legacy = fn (int $billId, ?int $contactId, float $total, string $method) => DB::table('bill_returns')->insert([
            'bill_id' => $billId, 'contact_id' => $contactId, 'total_value' => $total,
            'refund_method' => $method, 'created_at' => '2026-09-11 10:00:00', 'store_id' => $store->id,
        ]);
        $legacy($saleId, null, 20, 'نقدي');             // مرتجع بيع نقدي → cash_out 20
        $legacy($purchaseId, $supplier->id, 15, 'نقدي'); // مرتجع شراء نقدي → cash_in 15
        $legacy($saleId, null, 999, 'رصيد');            // على الرصيد → لا يمسّ الصندوق

        // مرتجع مستقل جديد → لا يمسّ الصندوق
        $this->createReturnViaApi($store, $customer->id, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 500],
        ], createdAt: '2026-09-11 11:00:00');

        $data = $this->asStore($store)
            ->getJson('/api/cash-box?created_at_from=2026-09-01 00:00:00&created_at_to=2026-09-30 23:59:59')
            ->assertOk()
            ->json('data');

        $this->assertMoney(115, $data['period']['cash_in']);
        $this->assertMoney(20, $data['period']['cash_out']);
        $this->assertMoney(95, $data['period']['net']);
        $this->assertMoney(95, $data['balance']);
        $returnRows = array_values(array_filter($data['transactions'], fn ($t) => $t['reference_type'] === 'bill_return'));
        $this->assertCount(2, $returnRows);
    }

    public function test_opening_balance_excludes_rows_exactly_at_period_start(): void
    {
        $store = $this->createStore();

        $this->asStore($store)->postJson('/api/expense/store', [
            'value' => 25,
            'created_at' => '2026-09-05 00:00:00',
        ])->assertStatus(201);

        $data = $this->asStore($store)
            ->getJson('/api/cash-box?created_at_from=2026-09-05 00:00:00&created_at_to=2026-09-05 23:59:59')
            ->assertOk()
            ->json('data');

        // strictly < from: the row at from belongs to the period
        $this->assertMoney(0, $data['opening_balance']);
        $this->assertMoney(25, $data['period']['expenses_total']);
        $this->assertMoney(-25, $data['balance']);
    }
}
