<?php

namespace App\Http\Requests\Payment;

use App\enums\ContactType;
use App\Http\Requests\BaseRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GetPaymentsRequest extends BaseRequest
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
            'contact_id' => 'sometimes|exists:contacts,id',
            'contact_type' => ['sometimes', Rule::in(ContactType::values())],
            'created_at_from' => 'sometimes',
            'created_at_to' => 'sometimes',
        ];
    }
}
