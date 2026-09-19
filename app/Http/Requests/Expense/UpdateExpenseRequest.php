<?php

namespace App\Http\Requests\Expense;

use App\Http\Requests\BaseRequest;

/**
 * تعديل حركة مصروف/سحب. النوع (kind) غير قابل للتعديل (§3.8) — إن أُرسل يُتجاهل
 * لأنه خارج القواعد فلا يظهر في validated().
 */
class UpdateExpenseRequest extends BaseRequest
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
        ];
    }
}
