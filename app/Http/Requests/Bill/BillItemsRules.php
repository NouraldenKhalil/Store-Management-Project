<?php

namespace App\Http\Requests\Bill;

use App\Support\Tenant;
use Closure;

/**
 * قواعد سطور الفاتورة المشتركة بين الإنشاء (StoreBillRequest) والتعديل (EditBillRequest).
 *
 * مجموع السطر (§0.3): quantity × price − discount، والحسم مبلغ لكامل السطر
 * بشرط 0 ≤ discount ≤ quantity × price (§3.1).
 */
trait BillItemsRules
{
    /**
     * @param bool $activeProductsOnly true عند الإنشاء: لا يُقبل منتج محذوف ناعماً.
     *                                  عند التعديل يُسمح به لأن الفاتورة القديمة قد تحتويه.
     */
    protected function itemsRules(bool $activeProductsOnly): array
    {
        $productExists = Tenant::exists('products');
        if ($activeProductsOnly) {
            $productExists->whereNull('deleted_at');
        }

        return [
            'items' => 'required|array|min:1',
            'items.*.product_id' => ['required', $productExists],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0', $this->discountNotAboveLineRule()],
        ];
    }

    /**
     * الحسم لا يتجاوز الكمية × السعر للسطر نفسه.
     * هامش 0.01 لاستيعاب تقريب النسبة المئوية في الواجهة؛ الحسم يُقصّ بعدها
     * إلى مجموع السطر عند الحفظ (BillRepository::normalizeLines).
     */
    protected function discountNotAboveLineRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $index = explode('.', $attribute)[1] ?? null;
            if ($index === null) {
                return;
            }
            $quantity = $this->input("items.{$index}.quantity");
            $price = $this->input("items.{$index}.price");

            // الكمية/السعر غير الصالحين تبلّغ عنهما قواعدهما الخاصة
            if (!is_numeric($value) || !is_numeric($quantity) || !is_numeric($price)) {
                return;
            }

            $lineGross = (float) $quantity * (float) $price;
            if ((float) $value > $lineGross + 0.01) {
                $lineNumber = (int) $index + 1;
                $fail("قيمة الحسم في السطر رقم {$lineNumber} لا يمكن أن تتجاوز مجموع السطر (الكمية × السعر)");
            }
        };
    }
}
