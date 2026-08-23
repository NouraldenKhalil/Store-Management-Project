<?php

namespace App\Http\Requests\BillReturn;

use App\enums\RefundMethod;
use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;

class StoreBillReturnRequest extends BaseRequest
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
            'refund_method' => ['required', Rule::in(RefundMethod::values())],
            'note' => 'nullable|string|max:255',
            'created_at' => [
                'required',
                'date',
                'date_format:Y-m-d H:i:s',
            ],
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:1',
            'items.*.price' => 'required|numeric|min:0',
        ];
    }

    public function messages(): array
    {
        return [
            'refund_method.required' => 'طريقة الاسترجاع مطلوبة',
            'refund_method.in' => 'طريقة الاسترجاع غير صحيحة',
            'items.required' => 'يجب اختيار منتج واحد على الأقل للاسترجاع',
            'items.min' => 'يجب اختيار منتج واحد على الأقل للاسترجاع',
            'items.*.quantity.min' => 'الكمية المرتجعة يجب أن تكون أكبر من الصفر',
        ];
    }
}
