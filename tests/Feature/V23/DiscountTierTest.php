<?php

namespace Tests\Feature\V23;

use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Tests\Feature\V13\V13TestCase;

/**
 * شرائح الحسم: إضافة بقواعد أصناف · تعديل يستبدل القواعد · ربط الزبون ·
 * الحذف يفكّ الربط · عزل المتاجر.
 */
class DiscountTierTest extends V13TestCase
{
    private function category($store, string $name): Category
    {
        return Category::create(['name' => $name, 'store_id' => $store->id]);
    }

    public function test_tier_with_category_rules_is_created_and_listed(): void
    {
        $store = $this->createStore();
        $solvents = $this->category($store, 'مذيبات');
        $fusion = $this->category($store, 'فيوجن');

        $id = $this->asStore($store)->postJson('/api/discount-tier/store', [
            'name' => 'موزع',
            'default_percent' => 10,
            'rules' => [
                ['category_id' => $solvents->id, 'percent' => 10],
                ['category_id' => $fusion->id, 'percent' => 17],
            ],
        ])->assertStatus(201)->json('data.tier.id');

        $tiers = $this->asStore($store)->getJson('/api/discount-tier')->assertOk()->json('data.tiers');
        $this->assertCount(1, $tiers);
        $this->assertSame($id, $tiers[0]['id']);
        $this->assertEquals(10, $tiers[0]['default_percent']);
        $this->assertEqualsCanonicalizing(
            [[$solvents->id, 10.0], [$fusion->id, 17.0]],
            array_map(fn ($r) => [$r['category_id'], (float) $r['percent']], $tiers[0]['rules'])
        );
    }

    public function test_update_replaces_rules(): void
    {
        $store = $this->createStore();
        $a = $this->category($store, 'أ');
        $b = $this->category($store, 'ب');

        $id = $this->asStore($store)->postJson('/api/discount-tier/store', [
            'name' => 'موزع', 'default_percent' => 10,
            'rules' => [['category_id' => $a->id, 'percent' => 15]],
        ])->json('data.tier.id');

        $this->asStore($store)->postJson("/api/discount-tier/$id", [
            'name' => 'موزع جملة', 'default_percent' => 12,
            'rules' => [['category_id' => $b->id, 'percent' => 20]],
        ])->assertOk()->assertJsonPath('data.tier.name', 'موزع جملة');

        $this->assertSame(1, DB::table('discount_tier_rules')->count());
        $this->assertDatabaseHas('discount_tier_rules', ['category_id' => $b->id, 'percent' => 20]);
    }

    public function test_contact_is_linked_and_unlinked_when_tier_deleted(): void
    {
        $store = $this->createStore();
        $contact = $this->createContact($store);
        $id = $this->asStore($store)->postJson('/api/discount-tier/store', [
            'name' => 'موزع', 'default_percent' => 10, 'rules' => [],
        ])->json('data.tier.id');

        $this->asStore($store)->postJson("/api/contact/{$contact->id}", [
            'name' => $contact->name,
            'discount_tier_id' => $id,
        ])->assertSuccessful();
        $this->assertSame($id, (int) DB::table('contacts')->where('id', $contact->id)->value('discount_tier_id'));

        $shown = $this->asStore($store)->getJson('/api/contact')->assertOk()->json();
        $this->assertStringContainsString('"discount_tier_id":' . $id, json_encode($shown));

        $this->asStore($store)->deleteJson("/api/discount-tier/$id")->assertOk();
        $this->assertNull(DB::table('contacts')->where('id', $contact->id)->value('discount_tier_id'));

        // إزالة الربط صراحةً بـ null مقبولة
        $this->asStore($store)->postJson("/api/contact/{$contact->id}", [
            'name' => $contact->name,
            'discount_tier_id' => null,
        ])->assertSuccessful();
    }

    public function test_invalid_input_and_other_stores_are_rejected(): void
    {
        $store = $this->createStore('أ');
        $other = $this->createStore('ب');
        $foreignCat = $this->category($other, 'غريب');

        $this->asStore($store)->postJson('/api/discount-tier/store', [
            'name' => 'موزع', 'default_percent' => 120, 'rules' => [],
        ])->assertStatus(422);

        $this->asStore($store)->postJson('/api/discount-tier/store', [
            'name' => 'موزع', 'default_percent' => 10,
            'rules' => [['category_id' => $foreignCat->id, 'percent' => 5]],
        ])->assertStatus(422);

        $theirs = $this->asStore($other)->postJson('/api/discount-tier/store', [
            'name' => 'موزع', 'default_percent' => 10, 'rules' => [],
        ])->assertStatus(201)->json('data.tier.id');

        // نفس الاسم مسموح في متجر آخر، لكن لا يُرى ولا يُعدّل منه
        $this->assertCount(0, $this->asStore($store)->getJson('/api/discount-tier')->json('data.tiers'));
        $this->asStore($store)->deleteJson("/api/discount-tier/$theirs")->assertNotFound();

        $contact = $this->createContact($store);
        $this->asStore($store)->postJson("/api/contact/{$contact->id}", [
            'name' => $contact->name, 'discount_tier_id' => $theirs,
        ])->assertStatus(422);
    }
}
