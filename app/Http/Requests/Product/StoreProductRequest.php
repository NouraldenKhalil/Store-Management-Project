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
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('cost_price') && $this->input('cost_price') === null) {
            $this->merge(['cost_price' => 0]);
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
            'price' => 'required|numeric',
            'cost_price' => 'nullable|numeric|min:0',
            'quantity' => 'required|numeric',
            'image' => 'nullable|image',
            'category_id' => ['required', Tenant::exists('categories')->withoutTrashed()],
            'unit_id' => ['required', Tenant::exists('units')->withoutTrashed()],
        ];
    }

    public function attributes(): array
    {
        return [
            'cost_price' => 'سعر الشراء (التكلفة)',
        ];
    }
}
