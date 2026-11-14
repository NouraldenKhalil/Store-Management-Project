<?php

namespace App\Http\Requests\Statistics;

use App\Support\Tenant;

/**
 * product_ids: قائمة مفصولة بفواصل، من 1 إلى 5 معرّفات، كلها من منتجات المتجر الحالي
 * (المحذوفة ناعماً مقبولة: لها حركات تاريخية).
 */
class ProductsMovementStatsRequest extends StatsRangeRequest
{
    protected function prepareForValidation(): void
    {
        $this->explodeIdList('product_ids');
    }

    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'product_ids' => 'required|array|min:1|max:5',
            'product_ids.*' => ['required', 'integer', 'distinct', Tenant::exists('products')],
        ]);
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'product_ids.max' => 'يمكن اختيار 5 منتجات على الأكثر',
            'product_ids.*.exists' => 'المنتج المحدد غير موجود',
        ]);
    }
}
