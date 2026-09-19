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
            'name' => 'sometimes|string',
            'description' => 'sometimes|string',
            'price' => 'sometimes|numeric',
            'cost_price' => 'sometimes|nullable|numeric|min:0',
            'quantity' => 'sometimes|numeric',
            'image' => 'sometimes|image',
            'category_id' => ['sometimes', Tenant::exists('categories')->withoutTrashed()],
            'unit_id' => ['sometimes', Tenant::exists('units')->withoutTrashed()],
        ];
    }

    public function attributes(): array
    {
        return [
            'cost_price' => 'سعر الشراء (التكلفة)',
        ];
    }
}
