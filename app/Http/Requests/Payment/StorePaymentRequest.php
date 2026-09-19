<?php

namespace App\Http\Requests\Payment;

use App\enums\PaymentDirection;
use App\Http\Requests\BaseRequest;
use App\Support\Tenant;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends BaseRequest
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
            'contact_id' => ['required', Tenant::exists('contacts')->withoutTrashed()],
            'value' => 'required|numeric',
            'direction' => ['required', Rule::in(PaymentDirection::values())],
            'note' => 'nullable|string|max:255',
            'created_at' => [
                'required',
                'date',
                'date_format:Y-m-d H:i:s',
            ],
        ];
    }
}
