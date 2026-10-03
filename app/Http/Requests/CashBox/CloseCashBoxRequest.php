<?php

namespace App\Http\Requests\CashBox;

use App\Http\Requests\BaseRequest;

/** إغلاق فترة الصندوق (§1.3 من مواصفات 1.9). */
class CloseCashBoxRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'note' => 'nullable|string|max:255',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'اسم الإغلاق',
            'note' => 'الملاحظة',
        ];
    }
}
