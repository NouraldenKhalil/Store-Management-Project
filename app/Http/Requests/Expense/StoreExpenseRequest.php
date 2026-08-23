<?php

namespace App\Http\Requests\Expense;

use App\Http\Requests\BaseRequest;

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
            'value' => 'required|numeric',
            'note' => 'nullable|string|max:255',
            'created_at' => [
                'required',
                'date',
                'date_format:Y-m-d H:i:s',
            ],
        ];
    }
}
