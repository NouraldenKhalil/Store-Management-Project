<?php

namespace App\Http\Requests\OpeningBalance;

use App\Http\Requests\BaseRequest;
use App\Support\Tenant;
use Closure;

class StoreOpeningBalanceRequest extends BaseRequest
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
            'contact_id' => [
                'required',
                'integer',
                Tenant::exists('contacts')->whereNull('deleted_at'),
            ],
            // القيمة موقّعة وفق §0.1: موجب = له (أنا مدين له) · سالب = عليه (هو مدين لي)
            'value' => [
                'bail',
                'required',
                'numeric',
                function (string $attribute, mixed $value, Closure $fail) {
                    if ((float) $value == 0.0) {
                        $fail('قيمة الرصيد السابق يجب أن تكون مختلفة عن الصفر');
                    }
                },
            ],
            'note' => 'nullable|string|max:255',
            'created_at' => [
                'required',
                'date',
                'date_format:Y-m-d H:i:s',
            ],
        ];
    }
}
