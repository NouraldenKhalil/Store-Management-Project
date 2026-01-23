<?php

namespace Database\Factories;

use App\Enums\BillType;
use App\Models\Contact;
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
        } else {
            $contact = Contact::where('type', 'زبون')->inRandomOrder()->first();
        }

        if (!$contact) {
            $contact = Contact::factory()->create([
                'type' => $type->value === 'مورد' ? 'مورد' : 'زبون'
            ]);
        }

        $totalValue = $this->faker->randomFloat(2, 100, 10000);

        if ($type->value === 'مورد') {
            $contact->update(['debts_value' => $contact->debts_value + $totalValue]);
        } else {
            $contact->update(['debts_value' => $contact->debts_value - $totalValue]);
        }

        return [
            'contact_id' => $contact->id,
            'type' => $type->value,
            'total_value' => $totalValue,
        ];
    }
}
