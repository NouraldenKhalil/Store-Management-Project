<?php

namespace Database\Factories;

use App\Models\Bill;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\BillItem>
 */
class Bill_itemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $bill = Bill::inRandomOrder()->first();

        $product = Product::inRandomOrder()->first();

        // تحديد الكمية والسعر بناءً على نوع الفاتورة
        $quantity = $this->faker->randomNumber(2);

        // سعر المنتج مع هامش ربح أو خصم
        $basePrice = $product->price;
        $price = match($bill->type) {
            'مورد' => $this->faker->randomFloat(2, $basePrice * 0.7, $basePrice * 0.9), // سعر شراء أقل
            'زبون عام' => $this->faker->randomFloat(2, $basePrice * 1.1, $basePrice * 1.3), // سعر بيع أعلى
            'زبون خاص' => $this->faker->randomFloat(2, $basePrice * 1.05, $basePrice * 1.2), // سعر أقل للزبون الخاص
            default => $basePrice,
        };

        return [
            'bill_id' => $bill->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'price' => $price,
            'store_id' => $bill->store_id
        ];
    }
}
