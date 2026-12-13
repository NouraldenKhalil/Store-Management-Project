<?php

namespace App\Http\Controllers;

use App\Http\Requests\DiscountTier\SaveDiscountTierRequest;
use App\Models\DiscountTier;
use App\Models\DiscountTierRule;
use App\Support\Tenant;
use App\Traits\ApiResponseTrait;
use Illuminate\Support\Facades\DB;

/**
 * شرائح الحسم (§2.3): قائمة · إضافة · تعديل (مع استبدال القواعد) · حذف.
 * حذف شريحة يفكّ ربطها عن زبائنها (nullOnDelete) فيعودون للسعر الطبيعي.
 */
class DiscountTierController extends Controller
{
    use ApiResponseTrait;

    public function index()
    {
        $tiers = DiscountTier::query()
            ->with('rules')
            ->withCount('contacts')
            ->orderBy('name')
            ->get();

        return $this->sendResponse(
            ['tiers' => $tiers->map(fn ($t) => $this->present($t))->values()],
            'تم الحصول على شرائح الحسم بنجاح'
        );
    }

    public function store(SaveDiscountTierRequest $request)
    {
        $tier = DB::transaction(function () use ($request) {
            $tier = DiscountTier::create([
                'store_id' => Tenant::id(),
                'name' => trim($request->validated('name')),
                'default_percent' => $request->validated('default_percent'),
            ]);
            $this->replaceRules($tier, $request->validated('rules') ?? []);

            return $tier;
        });

        return $this->sendResponse(
            ['tier' => $this->present($tier->fresh()->load('rules')->loadCount('contacts'))],
            'تمت إضافة الشريحة بنجاح',
            201
        );
    }

    public function update(SaveDiscountTierRequest $request, DiscountTier $discountTier)
    {
        DB::transaction(function () use ($request, $discountTier) {
            $discountTier->update([
                'name' => trim($request->validated('name')),
                'default_percent' => $request->validated('default_percent'),
            ]);
            $this->replaceRules($discountTier, $request->validated('rules') ?? []);
        });

        return $this->sendResponse(
            ['tier' => $this->present($discountTier->fresh()->load('rules')->loadCount('contacts'))],
            'تم تعديل الشريحة بنجاح'
        );
    }

    public function destroy(DiscountTier $discountTier)
    {
        $discountTier->delete();

        return $this->sendResponse([], 'تم حذف الشريحة بنجاح');
    }

    private function replaceRules(DiscountTier $tier, array $rules): void
    {
        DiscountTierRule::query()->where('discount_tier_id', $tier->id)->delete();
        foreach ($rules as $rule) {
            DiscountTierRule::create([
                'store_id' => $tier->store_id,
                'discount_tier_id' => $tier->id,
                'category_id' => (int) $rule['category_id'],
                'percent' => $rule['percent'],
            ]);
        }
    }

    private function present(DiscountTier $tier): array
    {
        return [
            'id' => (int) $tier->id,
            'name' => $tier->name,
            'default_percent' => (float) $tier->default_percent,
            'contacts_count' => (int) ($tier->contacts_count ?? 0),
            'rules' => $tier->rules->map(fn ($r) => [
                'category_id' => (int) $r->category_id,
                'percent' => (float) $r->percent,
            ])->values(),
        ];
    }
}
