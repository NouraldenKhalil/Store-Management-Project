<?php

namespace App\Http\Requests\Store;

use App\Http\Requests\BaseRequest;

/** هوية المحل (§1.3 من مواصفات 2.0) — كل الحقول اختيارية. */
class UpdateProfileRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'business_name' => 'nullable|string|max:255',
            'business_phone' => 'nullable|string|max:30',
            'business_address' => 'nullable|string|max:255',
            'logo' => 'nullable|image',
            // سعر صرف الدولار بالليرة — عرض وطباعة فقط. فارغ = غير محدَّد.
            'exchange_rate' => 'nullable|numeric|gt:0|max:99999999',
        ];
    }

    public function attributes(): array
    {
        return [
            'business_name' => 'اسم المحل',
            'business_phone' => 'هاتف المحل',
            'business_address' => 'العنوان',
            'logo' => 'الشعار',
        ];
    }
}
