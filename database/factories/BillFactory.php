<?php

namespace Database\Factories;

use App\Enums\BillType;
use App\Models\Contact;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Bill>
 */
class BillFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = $this->faker->randomElement(BillType::cases());

        $contact = null;

        if ($type->value === 'مورد') {
            $contact = Contact::where('type', 'مورد')->inRandomOrder()->first();
        } else if ($type->value === 'زبون خاص') {
            $contact = Contact::where('type', 'زبون')->inRandomOrder()->first();
        }

        $totalValue = $this->faker->randomFloat(2, 100, 10000);

        if ($type->value === 'مورد') {
            $contact->update(['debts_value' => $contact->debts_value + $totalValue]);
        } else if ($type->value === 'زبون خاص') {
            $contact->update(['debts_value' => $contact->debts_value - $totalValue]);
        }

        return [
            'contact_id' => $contact?->id,
            'type' => $type->value,
            'total_value' => $totalValue,
            'created_at' => $this->faker->dateTimeBetween('-1 years', 'now'),
            'store_id' => rand(1, 10),        ];
    }
}
