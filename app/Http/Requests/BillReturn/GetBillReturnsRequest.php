<?php

namespace App\Http\Requests\BillReturn;

use App\Http\Requests\BaseRequest;
use App\Support\Tenant;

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
            'contact_id' => ['sometimes', 'nullable', 'integer', Tenant::exists('contacts')],
            'created_at_from' => 'sometimes|nullable|date',
            'created_at_to' => 'sometimes|nullable|date',
        ];
    }
}
