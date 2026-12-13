<?php

namespace App\Http\Requests\Contact;

use App\Http\Requests\BaseRequest;
use App\Support\Tenant;

class StoreContactRequest extends BaseRequest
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
            'name' => [
                'required',
                'string',
                Tenant::unique('contacts', 'name'),
            ],
            'store_name' => 'nullable|string',
            'address' => 'required|string',
            // رقم الهاتف فريد داخل المتجر فقط (§3.9) — كان فريداً عبر كل المتاجر
            'phone_number' => [
                'required',
                'string',
                Tenant::unique('contacts', 'phone_number'),
            ],
            'type' => 'required|in:زبون,مورد,زبون ومورد',
            'discount_tier_id' => ['sometimes', 'nullable', 'integer', Tenant::exists('discount_tiers')],
            // توافق مع التطبيق القديم (≤1.2.1) §3.7: يتحوّل إلى قيد في opening_balances
            'opening_balance' => 'nullable|numeric',
        ];
    }
}
