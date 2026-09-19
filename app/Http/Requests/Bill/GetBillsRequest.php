<?php

namespace App\Http\Requests\Bill;

use App\enums\BillType;
use App\Http\Requests\BaseRequest;
use App\Support\Tenant;
use Illuminate\Validation\Rule;

class GetBillsRequest extends BaseRequest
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
            'contact_id' => ['sometimes', Tenant::exists('contacts')],
            'type' => ['sometimes', Rule::in(BillType::values())],
            'created_at_from' => 'sometimes',
            'created_at_to' => 'sometimes',
        ];
    }
}
