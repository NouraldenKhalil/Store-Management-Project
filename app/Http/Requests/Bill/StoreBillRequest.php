<?php

namespace App\Http\Requests\Bill;

use App\enums\BillType;
use App\Http\Requests\BaseRequest;
use App\Models\Product;
use App\Rules\CheckQuantityOfProductRule;
use Illuminate\Validation\Rule;

class StoreBillRequest extends BaseRequest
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
            'type' => ['required', Rule::in(BillType::values())],
            'contact_id' => [
                'required_if:type,' . !BillType::PUBLIC_CUSTOMER->value,
                Rule::requiredIf(function () {
                    return request()->type !== BillType::PUBLIC_CUSTOMER->value;
                }),
                'exists:contacts,id'
            ],
            'items' => 'required|array',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => [
                'required',
                'numeric',
                function ($attribute, $value, $fail) {
                    if (request()->type !== BillType::PRIVATE_CUSTOMER->value)
                        return;
                    $index = explode('.', $attribute)[1];
                    $product_id = request()->input("items.{$index}.product_id");

                    if (!$product_id) {
                        $fail('لم يتم العثور على معرف المنتج');
                        return;
                    }

                    $product = Product::find($product_id);

                    if (!$product) {
                        $fail('المنتج غير موجود');
                        return;
                    }

                    if ($product->quantity < $value) {
                        $fail("الكمية الموجودة لديك من المنتج {$product->name} غير كافية");
                    }
                }
            ],
            'items.*.price' => 'required|numeric',
            'created_at' => [
                'required',
                'date',
                'date_format:Y-m-d H:i:s',
            ],
            'paid' => 'required|integer|in:0,1',
        ];
    }
}
