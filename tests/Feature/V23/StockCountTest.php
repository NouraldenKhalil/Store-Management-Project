<?php

namespace Tests\Feature\V23;

use Illuminate\Support\Facades\DB;
use Tests\Feature\V15\V15TestCase;

/**
 * الجرد: POST /api/product/stock-count يثبّت الكمية الفعلية ويسجّل الفرق،
 * والتعديل يظهر في حركة المنتج.
 */
class StockCountTest extends V15TestCase
{
    private function stockCount($store, array $items, ?string $note = null)
    {
        return $this->asStore($store)->postJson('/api/product/stock-count', array_filter([
            'items' => $items,
            'note' => $note,
        ], fn ($v) => $v !== null));
    }

    private function quantity(int $productId): int
    {
        return (int) DB::table('products')->where('id', $productId)->value('quantity');
    }

    public function test_counted_quantities_are_saved_and_differences_logged(): void
    {
        $store = $this->createStore('متجر');
        $more = $this->createProduct($store, ['quantity' => 10]);
        $less = $this->createProduct($store, ['quantity' => 50]);
        $same = $this->createProduct($store, ['quantity' => 7]);

        $this->stockCount($store, [
            ['id' => $more->id, 'quantity' => 14],
            ['id' => $less->id, 'quantity' => 45],
            ['id' => $same->id, 'quantity' => 7],
        ], 'جرد آخر الشهر')->assertOk()->assertJson([
            'success' => true,
            'data' => ['adjusted' => 2, 'increase' => 4, 'decrease' => 5],
        ]);

        $this->assertSame(14, $this->quantity($more->id));
        $this->assertSame(45, $this->quantity($less->id));
        $this->assertSame(7, $this->quantity($same->id));

        $this->assertDatabaseHas('stock_adjustments', [
            'store_id' => $store->id, 'product_id' => $less->id,
            'old_quantity' => 50, 'new_quantity' => 45, 'difference' => -5,
            'note' => 'جرد آخر الشهر',
        ]);
        $this->assertSame(2, DB::table('stock_adjustments')->count());
    }

    public function test_resending_the_same_count_changes_nothing(): void
    {
        $store = $this->createStore('متجر');
        $product = $this->createProduct($store, ['quantity' => 10]);

        $this->stockCount($store, [['id' => $product->id, 'quantity' => 3]])->assertOk();
        $this->stockCount($store, [['id' => $product->id, 'quantity' => 3]])
            ->assertOk()->assertJson(['data' => ['adjusted' => 0]]);

        $this->assertSame(3, $this->quantity($product->id));
        $this->assertSame(1, DB::table('stock_adjustments')->count());
    }

    public function test_another_stores_product_is_rejected_and_nothing_is_written(): void
    {
        $store = $this->createStore('متجر');
        $other = $this->createStore('متجر آخر');
        $mine = $this->createProduct($store, ['quantity' => 10]);
        $theirs = $this->createProduct($other, ['quantity' => 10]);

        $this->stockCount($store, [
            ['id' => $mine->id, 'quantity' => 1],
            ['id' => $theirs->id, 'quantity' => 1],
        ])->assertStatus(422);

        $this->assertSame(10, $this->quantity($mine->id));
        $this->assertSame(10, $this->quantity($theirs->id));
    }

    public function test_negative_or_fractional_quantity_is_rejected(): void
    {
        $store = $this->createStore('متجر');
        $product = $this->createProduct($store, ['quantity' => 10]);

        $this->stockCount($store, [['id' => $product->id, 'quantity' => -1]])->assertStatus(422);
        $this->stockCount($store, [['id' => $product->id, 'quantity' => 2.5]])->assertStatus(422);
        $this->assertSame(10, $this->quantity($product->id));
    }

    public function test_adjustment_shows_in_product_movements(): void
    {
        $store = $this->createStore('متجر');
        $product = $this->createProduct($store, ['quantity' => 20]);

        $this->stockCount($store, [['id' => $product->id, 'quantity' => 17]])->assertOk();

        $res = $this->asStore($store)
            ->getJson("/api/product/{$product->id}/movements")
            ->assertOk();

        $this->assertSame(-3, (int) $res->json('data.summary.adjusted_qty'));
        $row = collect($res->json('data.movements'))->firstWhere('source', 'adjustment');
        $this->assertNotNull($row);
        $this->assertSame('جرد', $row['type']);
        $this->assertSame('out', $row['stock_effect']);
        $this->assertSame(3, (int) $row['quantity']);
        $this->assertSame(20, (int) $row['old_quantity']);
        $this->assertSame(17, (int) $row['new_quantity']);
    }
}
