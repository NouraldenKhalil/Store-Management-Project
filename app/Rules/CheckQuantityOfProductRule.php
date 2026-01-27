<?php

namespace App\Rules;

use App\Models\Product;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CheckQuantityOfProductRule implements ValidationRule
{
    public int $product_id;

    public int $quantity;

    public function __construct(int $product_id, int $quantity) {
        $this->product_id = $product_id;
        $this->quantity = $quantity;
    }
    /**
     * Run the validation rule.
     *
     * @param  \Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $product = Product::find($this->product_id);
        if ($product->quantity < $this->quantity) {
            $fail("الكمية الموجودة لديك من المنتج $product->name غير كافية");
        }
    }
}
