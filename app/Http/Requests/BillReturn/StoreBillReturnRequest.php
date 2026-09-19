<?php

namespace App\Http\Requests\BillReturn;

use App\Http\Requests\BaseRequest;
use App\Support\Tenant;

/**
 * مرتجع مستقل (مواصفات 1.3.0 §2.4 · §3.6).
 * التحقق من نوع جهة الاتصال ('زبون' أو 'زبون ومورد') يتم داخل BillReturnRepository::create
 * برسالة 'المرتجع متاح للزبائن فقط'.
 */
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
            'contact_id' => ['required', 'integer', Tenant::exists('contacts')->withoutTrashed()],
            'note' => 'nullable|string|max:255',
            'created_at' => [
                'required',
                'date',
                'date_format:Y-m-d H:i:s',
            ],
            'items' => 'required|array|min:1',
            'items.*.product_id' => ['required', 'integer', Tenant::exists('products')->withoutTrashed()],
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
        ];
    }

    public function messages(): array
    {
        return [
            'contact_id.required' => 'يجب اختيار الزبون',
            'contact_id.exists' => 'الزبون غير موجود',
            'items.required' => 'يجب اختيار منتج واحد على الأقل للاسترجاع',
            'items.min' => 'يجب اختيار منتج واحد على الأقل للاسترجاع',
            'items.*.product_id.exists' => 'أحد المنتجات المختارة غير موجود',
            'items.*.quantity.integer' => 'الكمية المرتجعة يجب أن تكون عدداً صحيحاً',
            'items.*.quantity.min' => 'الكمية المرتجعة يجب أن تكون أكبر من الصفر',
            'items.*.price.min' => 'السعر لا يمكن أن يكون سالباً',
        ];
    }
}
