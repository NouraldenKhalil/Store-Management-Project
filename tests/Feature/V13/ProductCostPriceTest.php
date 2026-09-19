<?php

namespace Tests\Feature\V13;

use App\Models\Category;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;

/**
 * §3.2 — cost_price قابل للتعديل يدوياً من نموذج المنتج · §3.9 على قواعد المنتج.
 */
class ProductCostPriceTest extends V13TestCase
{
    public function test_cost_price_on_create_update_and_show(): void
    {
        $store = $this->createStore();
        $category = Category::create(['name' => 'مواد', 'store_id' => $store->id]);
        $unit = Unit::create(['name' => 'كيلو', 'symbol' => 'كغ', 'store_id' => $store->id]);

        $this->asStore($store)->postJson('/api/product/store', [
            'name' => 'رز',
            'price' => 12,
            'cost_price' => 8.5,
            'quantity' => 40,
            'category_id' => $category->id,
            'unit_id' => $unit->id,
        ])->assertStatus(201);
        $id = (int) DB::table('products')->where('name', 'رز')->value('id');
        $this->assertMoney(8.5, $this->costPrice($id));

        $this->asStore($store)->getJson("/api/product/{$id}")
            ->assertOk()
            ->assertJsonPath('data.product.id', $id);
        $this->assertMoney(8.5, $this->asStore($store)->getJson("/api/product/{$id}")->json('data.product.cost_price'));

        // التطبيق القديم لا يرسل cost_price → لا يتغيّر
        $this->asStore($store)->postJson("/api/product/{$id}", ['price' => 13])->assertStatus(201);
        $this->assertMoney(8.5, $this->costPrice($id));

        $this->asStore($store)->postJson("/api/product/{$id}", ['cost_price' => 9.25])->assertStatus(201);
        $this->assertMoney(9.25, $this->costPrice($id));

        // حقل فارغ = تكلفة غير معروفة = 0
        $this->asStore($store)->postJson("/api/product/{$id}", ['cost_price' => null])->assertStatus(201);
        $this->assertMoney(0, $this->costPrice($id));

        $this->assertApiError($this->asStore($store)->postJson("/api/product/{$id}", ['cost_price' => -1]), 422);
        $this->assertMoney(0, $this->costPrice($id));
    }

    public function test_product_without_cost_price_defaults_to_zero(): void
    {
        $store = $this->createStore();
        $category = Category::create(['name' => 'مواد', 'store_id' => $store->id]);
        $unit = Unit::create(['name' => 'كيلو', 'symbol' => 'كغ', 'store_id' => $store->id]);

        $this->asStore($store)->postJson('/api/product/store', [
            'name' => 'سكر',
            'price' => 5,
            'quantity' => 1,
            'category_id' => $category->id,
            'unit_id' => $unit->id,
        ])->assertStatus(201);

        $this->assertMoney(0, DB::table('products')->where('name', 'سكر')->value('cost_price'));
    }

    public function test_product_cannot_use_another_store_category_or_unit(): void
    {
        $storeA = $this->createStore();
        $storeB = $this->createStore();
        $categoryA = Category::create(['name' => 'مواد', 'store_id' => $storeA->id]);
        $unitA = Unit::create(['name' => 'كيلو', 'symbol' => 'كغ', 'store_id' => $storeA->id]);
        $categoryB = Category::create(['name' => 'مواد', 'store_id' => $storeB->id]);
        $unitB = Unit::create(['name' => 'كيلو', 'symbol' => 'كغ', 'store_id' => $storeB->id]);

        $this->assertApiError($this->asStore($storeB)->postJson('/api/product/store', [
            'name' => 'منتج', 'price' => 1, 'quantity' => 1,
            'category_id' => $categoryA->id, 'unit_id' => $unitB->id,
        ]), 422);
        $this->assertApiError($this->asStore($storeB)->postJson('/api/product/store', [
            'name' => 'منتج', 'price' => 1, 'quantity' => 1,
            'category_id' => $categoryB->id, 'unit_id' => $unitA->id,
        ]), 422);
        $this->assertSame(0, DB::table('products')->count());
    }
}
