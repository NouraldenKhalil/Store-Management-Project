<?php

namespace App\Http\Requests\Product;

use App\Http\Requests\BaseRequest;
use App\Support\Tenant;

class UpdateProductRequest extends BaseRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * عمود products.cost_price غير قابل لـ null (افتراضي 0)، فالحقل المُرسَل
     * فارغاً يعني "تكلفة غير معروفة" = 0. غيابه تماماً (التطبيق القديم) لا يغيّره.
     *
     * والباركود (§1.2): تُقصّ الفراغات ويصبح النص الفارغ null — وهي الطريقة
     * التي يمسح بها التطبيق الباركود، وهي أيضاً ما يبقي قيد الفرادة
     * (store_id, barcode) صامتاً أمام أكثر من منتج بلا باركود.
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
            'name' => 'sometimes|string',
            'description' => 'sometimes|string',
            'barcode' => [
                'sometimes',
                'nullable',
                'string',
                'max:64',
                Tenant::unique('products', 'barcode')->ignore($this->route('product')),
            ],
            'price' => 'sometimes|numeric',
            'cost_price' => 'sometimes|nullable|numeric|min:0',
            'quantity' => 'sometimes|numeric',
            'image' => 'sometimes|image',
            'category_id' => ['sometimes', Tenant::exists('categories')->withoutTrashed()],
            'unit_id' => ['sometimes', Tenant::exists('units')->withoutTrashed()],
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
