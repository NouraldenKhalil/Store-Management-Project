<?php

namespace App\Http\Requests\Product;

use App\Http\Requests\BaseRequest;

class GetProductMovementsRequest extends BaseRequest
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
     * التاريخان اختياريان (§2.11) — بدونهما تُعرض كل الفترة.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'created_at_from' => 'nullable|date',
            'created_at_to' => 'nullable|date',
        ];
    }
}
