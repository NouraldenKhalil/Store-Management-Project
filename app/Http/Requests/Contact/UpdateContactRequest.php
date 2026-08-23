<?php

namespace App\Http\Requests\Contact;

use App\Http\Requests\BaseRequest;
use App\Models\Contact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Tymon\JWTAuth\Facades\JWTAuth;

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
                Rule::unique('contacts')->where(function ($query) {
                    return $query->where('store_id', JWTAuth::user()->id);
                })->ignore($contactId)
            ],
            'store_name' => 'sometimes|string',
            'address' => 'sometimes|string',
            'phone_number' => ['sometimes', 'string', Rule::unique('contacts', 'phone_number')->ignore($this->route('contact'))],
            'type' => 'sometimes|in:زبون ومورد',
        ];
    }
}
