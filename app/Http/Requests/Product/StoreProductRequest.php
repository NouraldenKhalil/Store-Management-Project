<?php

namespace App\Http\Requests\Product;

use App\Http\Requests\BaseRequest;
use App\Support\Tenant;

class StoreProductRequest extends BaseRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * عمود products.cost_price غير قابل لـ null (افتراضي 0)، فالحقل الفارغ
     * (يصل null بسبب ConvertEmptyStringsToNull) يعني "تكلفة غير معروفة" = 0.
     *
     * والباركود (§1.2): تُقصّ الفراغات ويصبح النص الفارغ null — قيد الفرادة
     * (store_id, barcode) يسمح بتكرار NULL وحده، فلو حُفظ '' لاصطدم به كل
     * منتج لاحق بلا باركود.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('cost_price') && $this->input('cost_price') === null) {
            $this->merge(['cost_price' => 0]);
        }

        if ($this->has('barcode')) {
            $this->merge(['barcode' => $this->normalizedBarcode()]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string',
            'description' => 'nullable|string',
            'barcode' => ['nullable', 'string', 'max:64', Tenant::unique('products', 'barcode')],
            'price' => 'required|numeric',
            'cost_price' => 'nullable|numeric|min:0',
            'quantity' => 'required|numeric',
            'image' => 'nullable|image',
            'category_id' => ['required', Tenant::exists('categories')->withoutTrashed()],
            'unit_id' => ['required', Tenant::exists('units')->withoutTrashed()],
        ];
    }

    public function messages(): array
    {
        return [
            'barcode.unique' => 'هذا الباركود مسجَّل لمنتج آخر',
        ];
    }

    public function attributes(): array
    {
        return [
            'barcode' => 'الباركود',
            'cost_price' => 'سعر الشراء (التكلفة)',
        ];
    }

    /**
     * القيمة المُنظَّفة للباركود: نص مقصوص، أو null للفارغ. القيم غير النصّية
     * تُترك كما هي ليردّها التحقق برسالة واضحة بدل أن تنهار هنا.
     */
    private function normalizedBarcode(): mixed
    {
        $barcode = $this->input('barcode');

        if (!is_scalar($barcode)) {
            return $barcode;
        }

        $barcode = trim((string) $barcode);

        return $barcode === '' ? null : $barcode;
    }
}
