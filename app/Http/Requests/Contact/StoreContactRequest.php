<?php

namespace App\Http\Requests\Contact;

use App\Http\Requests\BaseRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Tymon\JWTAuth\Facades\JWTAuth;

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
                Rule::unique('contacts')->where(function ($query) {
                    return $query->where('store_id', JWTAuth::user()->id);
                })
            ],
            'store_name' => 'nullable|string',
            'address' => 'required|string',
            'phone_number' => 'required|string|unique:contacts,phone_number',
            'type' => 'required|in:زبون,مورد,زبون ومورد',
            'opening_balance' => 'nullable|numeric',
        ];
    }
}
