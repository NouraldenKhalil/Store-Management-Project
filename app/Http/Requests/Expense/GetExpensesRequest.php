<?php

namespace App\Http\Requests\Expense;

use App\enums\ExpenseKind;
use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;

class GetExpensesRequest extends BaseRequest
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
            'kind' => ['nullable', Rule::in(ExpenseKind::values())],
            'created_at_from' => 'nullable|date',
            'created_at_to' => 'nullable|date',
        ];
    }

    public function attributes(): array
    {
        return [
            'kind' => 'نوع الحركة',
        ];
    }
}
