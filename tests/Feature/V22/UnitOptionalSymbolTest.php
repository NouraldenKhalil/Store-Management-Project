<?php

namespace Tests\Feature\V22;

use Illuminate\Support\Facades\DB;
use Tests\Feature\V13\V13TestCase;

/**
 * رمز وحدة القياس اختياري: يكفي الاسم («كيلو»)، ويمكن تعديل الاسم والرمز لاحقاً.
 */
class UnitOptionalSymbolTest extends V13TestCase
{
    public function test_a_unit_can_be_created_with_a_name_only(): void
    {
        $store = $this->createStore();

        $this->asStore($store)->postJson('/api/unit/store', ['name' => 'كيلو'])
            ->assertSuccessful();

        $this->assertNull(DB::table('units')->where('name', 'كيلو')->value('symbol'));
    }

    public function test_an_empty_symbol_is_stored_as_null(): void
    {
        $store = $this->createStore();

        $this->asStore($store)->postJson('/api/unit/store', ['name' => 'كيلو', 'symbol' => '  '])
            ->assertSuccessful();

        $this->assertNull(DB::table('units')->where('name', 'كيلو')->value('symbol'));
    }

    public function test_several_units_without_a_symbol_do_not_collide(): void
    {
        $store = $this->createStore();

        $this->asStore($store)->postJson('/api/unit/store', ['name' => 'كيلو'])->assertSuccessful();
        $this->asStore($store)->postJson('/api/unit/store', ['name' => 'متر'])->assertSuccessful();
        $this->asStore($store)->postJson('/api/unit/store', ['name' => 'كيس', 'symbol' => ''])->assertSuccessful();

        $this->assertSame(3, DB::table('units')->where('store_id', $store->id)->count());
    }

    public function test_symbols_with_any_characters_are_accepted(): void
    {
        $store = $this->createStore();

        $this->asStore($store)->postJson('/api/unit/store', ['name' => 'علبة', 'symbol' => 'ع/12 & كرتونة'])
            ->assertSuccessful();
    }

    public function test_a_given_symbol_must_still_be_unique(): void
    {
        $store = $this->createStore();

        $this->asStore($store)->postJson('/api/unit/store', ['name' => 'كيلو', 'symbol' => 'كغ'])->assertSuccessful();
        $this->asStore($store)->postJson('/api/unit/store', ['name' => 'كيلوغرام', 'symbol' => 'كغ'])->assertStatus(422);
    }

    public function test_name_and_symbol_can_be_edited_and_the_symbol_cleared(): void
    {
        $store = $this->createStore();
        $this->asStore($store)->postJson('/api/unit/store', ['name' => 'كيلو', 'symbol' => 'كغ'])->assertSuccessful();
        $id = (int) DB::table('units')->where('store_id', $store->id)->value('id');

        $this->asStore($store)->postJson("/api/unit/$id", ['name' => 'كيلوغرام', 'symbol' => 'kg'])->assertSuccessful();
        $this->assertSame('kg', DB::table('units')->where('id', $id)->value('symbol'));
        $this->assertSame('كيلوغرام', DB::table('units')->where('id', $id)->value('name'));

        // الحفظ بلا تغيير الرمز لا يصطدم بقيد التفرّد مع نفسه.
        $this->asStore($store)->postJson("/api/unit/$id", ['name' => 'كيلوغرام', 'symbol' => 'kg'])->assertSuccessful();

        $this->asStore($store)->postJson("/api/unit/$id", ['name' => 'كيلوغرام', 'symbol' => ''])->assertSuccessful();
        $this->assertNull(DB::table('units')->where('id', $id)->value('symbol'));
    }
}
