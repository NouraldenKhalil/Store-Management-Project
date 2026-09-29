<?php

namespace App\Http\Requests\Product;

use App\Http\Requests\BaseRequest;
use App\Support\Tenant;
use Closure;

/**
 * تعديل أسعار عدة منتجات بطلب واحد (§1.1 من مواصفات 1.5.0).
 *
 *   { "items": [ { "id": 12, "price": 120.5 }, { "id": 13, "cost_price": 80 } ] }
 *
 * الحقلان `price` و`cost_price` اختياريان لكل عنصر، ويجب وجود أحدهما على الأقل:
 * الحقل الغائب يعني «بلا تغيير» ولا يُكتب إطلاقاً (المستودع يتجاهله)، فإرسال
 * `price` وحده لا يمسّ `cost_price`. ولمّا كان العمودان غير قابلين لـ null في
 * القاعدة، تُعامَل القيمة null معاملة الغياب (النص الفارغ يصل null بسبب
 * ConvertEmptyStringsToNull) فلا تُصفَّر بها قيمة محفوظة.
 *
 * المعرّفات مقيّدة بالمتجر الحالي (Tenant::exists + withoutTrashed): لا يسعّر
 * متجرٌ منتجَ متجرٍ آخر، ولا منتجاً محذوفاً ناعماً.
 */
class BulkPricesRequest extends BaseRequest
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
            'items' => 'required|array|min:1|max:500',
            'items.*' => ['array', $this->atLeastOnePriceRule()],
            'items.*.id' => [
                'required',
                'integer',
                'distinct',
                Tenant::exists('products')->withoutTrashed(),
            ],
            'items.*.price' => 'nullable|numeric|min:0',
            'items.*.cost_price' => 'nullable|numeric|min:0',
        ];
    }

    /**
     * عنصر لا يحمل سعر مبيع ولا رأس مال لا معنى له: لو مرّ لَما كُتب شيء
     * وعُدّ مع ذلك ضمن «المحدَّثة»، فيُردّ صراحةً.
     */
    protected function atLeastOnePriceRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            // العنصر غير المصفوفة تبلّغ عنه قاعدة array الخاصة به
            if (!is_array($value)) {
                return;
            }

            if (!$this->hasPrice($value, 'price') && !$this->hasPrice($value, 'cost_price')) {
                $fail('لا يوجد سعر لتحديثه');
            }
        };
    }

    /**
     * الحقل موجود فعلاً بقيمة: الغياب و null سواء (كلاهما «بلا تغيير»).
     *
     * @param array<string, mixed> $item
     */
    private function hasPrice(array $item, string $key): bool
    {
        return array_key_exists($key, $item) && $item[$key] !== null;
    }

    public function messages(): array
    {
        return [
            'items.*.id.distinct' => 'المنتج مكرر في الطلب',
            'items.*.id.exists' => 'المنتج غير موجود',
        ];
    }

    public function attributes(): array
    {
        return [
            'items' => 'المنتجات',
            'items.*.id' => 'المنتج',
            'items.*.price' => 'سعر المبيع',
            'items.*.cost_price' => 'رأس المال',
        ];
    }
}
