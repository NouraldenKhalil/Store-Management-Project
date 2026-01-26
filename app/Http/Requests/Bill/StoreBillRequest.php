<?php

namespace App\Http\Requests\Bill;

use App\enums\BillType;
use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;

class StoreBillRequest extends BaseRequest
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
            'type' => ['required', Rule::in(BillType::values())],
            'contact_id' => [
                'required_if:type,' . !BillType::PUBLIC_CUSTOMER->value,
                Rule::requiredIf(function () {
                    return request()->type !== BillType::PUBLIC_CUSTOMER->value;
                }),
                'exists:contacts,id'
            ],
            'items' => 'required|array',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric',
            'items.*.price' => 'required|numeric',
            'created_at' => [
                'required',
                'date',
                'date_format:Y-m-d H:i:s',
            ],
        ];
    }
}
