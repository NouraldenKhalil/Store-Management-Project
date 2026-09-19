<?php

namespace App\Http\Requests\Bill;

use App\enums\BillType;
use App\Http\Requests\BaseRequest;
use App\Models\Product;
use App\Support\Tenant;
use Illuminate\Validation\Rule;

class StoreBillRequest extends BaseRequest
{
    use BillItemsRules;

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
        $rules = [
            'type' => ['required', Rule::in(BillType::values())],
            'contact_id' => [
                'nullable',
                Rule::requiredIf(function () {
                    return $this->input('type') !== BillType::PUBLIC_CUSTOMER->value;
                }),
                Tenant::exists('contacts')->whereNull('deleted_at'),
            ],
            'note' => 'nullable|string|max:2000',
            'created_at' => [
                'required',
                'date',
                'date_format:Y-m-d H:i:s',
            ],
            'paid' => 'required|integer|in:0,1',
        ];

        $rules = array_merge($rules, $this->itemsRules(true));

        // فاتورة الزبون الخاص: لا تتجاوز المخزون (مجموع كل سطور المنتج نفسه)
        $rules['items.*.quantity'][] = function ($attribute, $value, $fail) {
            if ($this->input('type') !== BillType::PRIVATE_CUSTOMER->value) {
                return;
            }
            $index = explode('.', $attribute)[1];
            $product_id = $this->input("items.{$index}.product_id");

            if (!$product_id) {
                $fail('لم يتم العثور على معرف المنتج');
                return;
            }

            $product = Product::find($product_id);

            if (!$product) {
                $fail('المنتج غير موجود');
                return;
            }

            $requested = 0;
            foreach ((array) $this->input('items', []) as $item) {
                if (isset($item['product_id']) && $item['product_id'] == $product_id && is_numeric($item['quantity'] ?? null)) {
                    $requested += $item['quantity'];
                }
            }

            if ($product->quantity < $requested) {
                $fail("الكمية الموجودة لديك من المنتج {$product->name} غير كافية");
            }
        };

        return $rules;
    }
}
