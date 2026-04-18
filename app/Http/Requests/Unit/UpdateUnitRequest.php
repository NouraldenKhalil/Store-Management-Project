<?php

namespace App\Http\Requests\Unit;

use App\Http\Requests\BaseRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Tymon\JWTAuth\Facades\JWTAuth;

class UpdateUnitRequest extends BaseRequest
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
        $unitId = $this->route('unit');

        return [
            'name' => [
                'required',
                'string',
                Rule::unique('units')->where(function ($query) {
                    return $query->where('store_id', $this->store_id);
                })->ignore($unitId)
            ],
            'symbol' => [
                'required',
                'string',
                Rule::unique('units')->where(function ($query) {
                    return $query->where('store_id', JWTAuth::user()->id);
                })->ignore($unitId)
            ],
        ];
    }
}
