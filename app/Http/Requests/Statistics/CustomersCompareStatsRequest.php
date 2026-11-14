<?php

namespace App\Http\Requests\Statistics;

use App\Support\Tenant;

/**
 * contact_ids: قائمة مفصولة بفواصل، من 1 إلى 5 معرّفات، كلها من جهات المتجر الحالي.
 */
class CustomersCompareStatsRequest extends StatsRangeRequest
{
    protected function prepareForValidation(): void
    {
        $this->explodeIdList('contact_ids');
    }

    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'contact_ids' => 'required|array|min:1|max:5',
            'contact_ids.*' => ['required', 'integer', 'distinct', Tenant::exists('contacts')],
        ]);
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'contact_ids.max' => 'يمكن اختيار 5 زبائن على الأكثر',
            'contact_ids.*.exists' => 'الزبون المحدد غير موجود',
        ]);
    }
}
