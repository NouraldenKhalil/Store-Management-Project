<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contact_id' => Contact::inRandomOrder()->first()->id ?? Contact::factory()->create()->id,
            'value' => $this->faker->randomFloat(2, 100, 10000),
            'created_at' => $this->faker->dateTimeBetween('-1 years', 'now'),
            'store_id' => rand(1, 10),
        ];
    }
}
