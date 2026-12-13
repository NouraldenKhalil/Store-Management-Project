<?php

namespace App\Http\Requests\DiscountTier;

use App\Http\Requests\BaseRequest;
use App\Support\Tenant;

/**
 * إنشاء/تعديل شريحة حسم:
 *
 *   { "name": "موزع", "default_percent": 10,
 *     "rules": [ { "category_id": 3, "percent": 15 } ] }
 *
 * `rules` تُستبدل كاملة عند التعديل (القائمة المرسلة هي الحالة الجديدة).
 */
class SaveDiscountTierRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $unique = Tenant::unique('discount_tiers', 'name');
        if ($this->route('discountTier')) {
            $unique = $unique->ignore($this->route('discountTier'));
        }

        return [
            'name' => ['required', 'string', 'max:50', $unique],
            'default_percent' => 'required|numeric|min:0|max:100',
            'rules' => 'present|array|max:200',
            'rules.*.category_id' => [
                'required',
                'integer',
                'distinct',
                Tenant::exists('categories')->withoutTrashed(),
            ],
            'rules.*.percent' => 'required|numeric|min:0|max:100',
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'في شريحة بنفس الاسم',
            'rules.*.category_id.distinct' => 'الصنف مكرر في الشريحة',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'اسم الشريحة',
            'default_percent' => 'الحسم العام',
            'rules.*.percent' => 'نسبة الحسم',
            'rules.*.category_id' => 'الصنف',
        ];
    }
}
