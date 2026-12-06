<?php

namespace App\Http\Requests\Product;

use App\Http\Requests\BaseRequest;
use App\Support\Tenant;

/**
 * الجرد: تثبيت الكمية الفعلية لعدة منتجات بطلب واحد.
 *
 *   { "items": [ { "id": 12, "quantity": 40 } ], "note": "جرد آخر الشهر" }
 *
 * `quantity` هي الكمية المعدودة فعلاً (مطلقة لا فرق)، فإعادة إرسال الطلب
 * نفسه لا تغيّر شيئاً ولا تُنشئ سجلاً ثانياً.
 */
class StockCountRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => 'required|array|min:1|max:500',
            'items.*' => 'array',
            'items.*.id' => [
                'required',
                'integer',
                'distinct',
                Tenant::exists('products')->withoutTrashed(),
            ],
            'items.*.quantity' => 'required|integer|min:0',
            'note' => 'nullable|string|max:255',
        ];
    }

    public function messages(): array
    {
        return [
            'items.*.id.distinct' => 'المنتج مكرر في الطلب',
        ];
    }

    public function attributes(): array
    {
        return [
            'items.*.quantity' => 'الكمية الفعلية',
            'note' => 'الملاحظة',
        ];
    }
}
