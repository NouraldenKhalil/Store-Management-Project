<?php

namespace App\Http\Requests\Unit;

use App\Http\Requests\BaseRequest;
use App\Support\Tenant;

class StoreUnitRequest extends BaseRequest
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
    /** الرمز اختياري: الفراغ يُحفظ null فلا تتصادم الوحدات بلا رمز. */
    protected function prepareForValidation(): void
    {
        $this->merge(UnitInput::normalize($this->all()));
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Tenant::unique('units', 'name'),
            ],
            // اختياري، وبأي أحرف. إن أُدخل يبقى فريداً داخل المحل.
            'symbol' => [
                'nullable',
                'string',
                'max:50',
                Tenant::unique('units', 'symbol'),
            ],
        ];
    }
}
