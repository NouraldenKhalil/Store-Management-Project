<?php

namespace App\Http\Requests\Bill;

use App\enums\BillStatus;
use App\enums\BillType;
use App\Http\Requests\BaseRequest;
use App\Models\Bill;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GetBillsRequest extends BaseRequest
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
            'type' => ['sometimes', Rule::in(BillType::values())],
            'status' => ['sometimes', Rule::in(BillStatus::values())],
            'created_at_from' => 'sometimes',
            'created_at_to' => 'sometimes',
        ];
    }
}
