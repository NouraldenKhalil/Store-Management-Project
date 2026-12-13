<?php

namespace App\Http\Requests\Contact;

use App\Http\Requests\BaseRequest;
use App\Support\Tenant;

class UpdateContactRequest extends BaseRequest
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
        $contactId = $this->route('contact');

        return [
            'name' => [
                'required',
                'string',
                Tenant::unique('contacts', 'name')->ignore($contactId),
            ],
            'store_name' => 'sometimes|string',
            'address' => 'sometimes|string',
            // رقم الهاتف فريد داخل المتجر فقط (§3.9)
            'phone_number' => [
                'sometimes',
                'string',
                Tenant::unique('contacts', 'phone_number')->ignore($contactId),
            ],
            'type' => 'sometimes|in:زبون ومورد',
            'discount_tier_id' => ['sometimes', 'nullable', 'integer', Tenant::exists('discount_tiers')],
        ];
    }
}
