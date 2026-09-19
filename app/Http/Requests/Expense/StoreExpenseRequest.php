<?php

namespace App\Http\Requests\Expense;

use App\enums\ExpenseKind;
use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;

class StoreExpenseRequest extends BaseRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'value' => 'required|numeric|gt:0',
            'note' => 'nullable|string|max:255',
            // اختياري للتوافق مع التطبيق القديم (≤1.2.1) — الافتراضي 'مصروف'
            'kind' => ['nullable', Rule::in(ExpenseKind::values())],
            'created_at' => [
                'required',
                'date',
                'date_format:Y-m-d H:i:s',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'value.gt' => 'يجب أن تكون القيمة أكبر من صفر',
        ];
    }

    public function attributes(): array
    {
        return [
            'note' => 'الملاحظة',
            'kind' => 'نوع الحركة',
        ];
    }
}
