<?php

namespace App\Http\Requests\Unit;

use App\Http\Requests\BaseRequest;
use App\Support\Tenant;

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
                Tenant::unique('units', 'name')->ignore($unitId),
            ],
            'symbol' => [
                'required',
                'string',
                Tenant::unique('units', 'symbol')->ignore($unitId),
            ],
        ];
    }
}
