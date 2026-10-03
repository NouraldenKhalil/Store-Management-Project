<?php

namespace Tests\Feature\V19;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\V13\V13TestCase;

/**
 * إغلاق فترة الصندوق والإيداع (§1 و§2 و§9 من مواصفات 1.9).
 */
class CashBoxClosingTest extends V13TestCase
{
    private function cashBox($store, array $query = []): TestResponse
    {
        return $this->asStore($store)->getJson('/api/cash-box?' . http_build_query($query));
    }

    private function close($store, string $name): TestResponse
    {
        return $this->asStore($store)->postJson('/api/cash-box/closings', ['name' => $name]);
    }

    /** إيداع نقدي مباشر في دفتر حركات الصندوق. */
    private function deposit($store, float $value, string $note, string $at): void
    {
        DB::table('expenses')->insert([
            'value' => $value,
            'note' => $note,
            'kind' => 'إيداع',
            'created_at' => $at,
            'store_id' => $store->id,
        ]);
    }

    private function expense($store, float $value, string $at): void
    {
        DB::table('expenses')->insert([
            'value' => $value,
            'note' => 'مصروف',
            'kind' => 'مصروف',
            'created_at' => $at,
            'store_id' => $store->id,
        ]);
    }

    /* ------------------------------ الإيداع ------------------------------ */

    public function test_a_deposit_raises_the_cash_box_balance(): void
    {
        $store = $this->createStore('متجر');
        $this->deposit($store, 5000, 'رأس مال', now()->format('Y-m-d H:i:s'));

        $response = $this->cashBox($store)->assertOk();

        $this->assertEqualsWithDelta(5000.0, $response->json('data.balance'), 0.001);
        $this->assertEqualsWithDelta(5000.0, $response->json('data.period.deposits_total'), 0.001);
    }

    public function test_a_deposit_is_excluded_from_profits(): void
    {
        $store = $this->createStore('متجر');
        $this->deposit($store, 5000, 'رأس مال', now()->format('Y-m-d H:i:s'));

        $response = $this->asStore($store)->getJson(
            '/api/report/profits?' . http_build_query([
                'created_at_from' => now()->subDay()->format('Y-m-d H:i:s'),
                'created_at_to' => now()->addDay()->format('Y-m-d H:i:s'),
            ])
        )->assertOk();

        // المال المودَع ليس مبيعاً: احتسابه ربحاً يضخّم الأرقام.
        $this->assertSame(0.0, (float) $response->json('data.net_profit'));
    }

    /* ------------------------------ الإغلاق ------------------------------ */

    public function test_closing_records_the_current_balance_and_deletes_nothing(): void
    {
        $store = $this->createStore('متجر');
        $this->deposit($store, 1200, 'إيداع', now()->format('Y-m-d H:i:s'));
        $expensesBefore = DB::table('expenses')->where('store_id', $store->id)->count();

        $this->close($store, 'إغلاق أيلول')
            ->assertOk()
            ->assertJsonPath('data.balance', 1200);

        $this->assertDatabaseHas('cash_box_closings', [
            'store_id' => $store->id,
            'name' => 'إغلاق أيلول',
            'balance' => 1200,
        ]);

        // نقطة فاصلة لا عملية حذف.
        $this->assertSame(
            $expensesBefore,
            DB::table('expenses')->where('store_id', $store->id)->count()
        );
    }

    public function test_the_cash_box_starts_from_zero_after_a_closing(): void
    {
        $store = $this->createStore('متجر');
        $this->deposit($store, 1200, 'إيداع', now()->subHour()->format('Y-m-d H:i:s'));

        $this->close($store, 'إغلاق')->assertOk();

        $this->assertEqualsWithDelta(0.0, $this->cashBox($store)->assertOk()->json('data.balance'), 0.001);
    }

    public function test_a_movement_after_the_closing_counts_again(): void
    {
        $store = $this->createStore('متجر');
        $this->deposit($store, 1200, 'قديم', now()->subHour()->format('Y-m-d H:i:s'));
        $this->close($store, 'إغلاق')->assertOk();

        $this->deposit($store, 300, 'جديد', now()->format('Y-m-d H:i:s'));

        $this->assertEqualsWithDelta(300.0, $this->cashBox($store)->assertOk()->json('data.balance'), 0.001);
    }

    public function test_an_explicit_range_ignores_closings(): void
    {
        $store = $this->createStore('متجر');
        $this->deposit($store, 1200, 'إيداع', now()->subHour()->format('Y-m-d H:i:s'));
        $this->close($store, 'إغلاق')->assertOk();

        // المدى الصريح يغطّي ما قبل الإغلاق، فالحركة تظهر رغم الإغلاق.
        $response = $this->cashBox($store, [
            'created_at_from' => now()->subDay()->format('Y-m-d H:i:s'),
            'created_at_to' => now()->addDay()->format('Y-m-d H:i:s'),
        ])->assertOk();

        $this->assertEqualsWithDelta(1200.0, $response->json('data.period.deposits_total'), 0.001);
    }

    public function test_an_archived_period_is_readable_with_its_own_bounds(): void
    {
        $store = $this->createStore('متجر');

        // `closed_at` تؤخذ من الساعة لحظةَ الإغلاق، فيلزم ضبطها صراحةً
        // وإلا وقع الإغلاقان في الثانية نفسها واختلطت الفترتان.
        $this->deposit($store, 1000, 'أولى', now()->subHours(4)->format('Y-m-d H:i:s'));

        $this->travelTo(now()->subHours(3));
        $first = $this->close($store, 'الفترة الأولى')->assertOk()->json('data.id');

        $this->travelBack();
        $this->deposit($store, 400, 'ثانية', now()->subHours(2)->format('Y-m-d H:i:s'));

        $this->travelTo(now()->subHour());
        $second = $this->close($store, 'الفترة الثانية')->assertOk()->json('data.id');
        $this->travelBack();

        // كل فترة تحمل حركاتها وحدها.
        $this->assertEqualsWithDelta(
            1000.0,
            $this->asStore($store)->getJson("/api/cash-box/closings/$first")
                ->assertOk()->json('data.period.deposits_total'),
            0.001
        );
        $this->assertEqualsWithDelta(
            400.0,
            $this->asStore($store)->getJson("/api/cash-box/closings/$second")
                ->assertOk()->json('data.period.deposits_total'),
            0.001
        );
    }

    public function test_closings_are_listed_newest_first_and_isolated_per_store(): void
    {
        $store = $this->createStore('متجر أول');
        $other = $this->createStore('متجر ثانٍ');

        $this->close($store, 'الأقدم')->assertOk();
        $this->close($store, 'الأحدث')->assertOk();
        $this->close($other, 'متجر آخر')->assertOk();

        $names = array_column(
            $this->asStore($store)->getJson('/api/cash-box/closings')->assertOk()->json('data'),
            'name'
        );

        $this->assertSame(['الأحدث', 'الأقدم'], $names);
    }

    public function test_a_closing_requires_a_name(): void
    {
        $store = $this->createStore('متجر');

        $this->asStore($store)->postJson('/api/cash-box/closings', [])->assertStatus(422);
    }

    public function test_an_expense_still_lowers_the_balance_after_a_closing(): void
    {
        $store = $this->createStore('متجر');
        $this->close($store, 'إغلاق')->assertOk();

        $this->deposit($store, 500, 'إيداع', now()->format('Y-m-d H:i:s'));
        $this->expense($store, 200, now()->format('Y-m-d H:i:s'));

        $this->assertEqualsWithDelta(300.0, $this->cashBox($store)->assertOk()->json('data.balance'), 0.001);
    }
}
