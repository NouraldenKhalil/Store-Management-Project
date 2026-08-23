<?php

namespace App\Http\Requests\BillReturn;

use App\enums\RefundMethod;
use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;

class GetBillReturnsRequest extends BaseRequest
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
            'bill_id' => 'sometimes|exists:bills,id',
            'contact_id' => 'sometimes|exists:contacts,id',
            'refund_method' => ['sometimes', Rule::in(RefundMethod::values())],
            'created_at_from' => 'sometimes',
            'created_at_to' => 'sometimes',
        ];
    }
}
