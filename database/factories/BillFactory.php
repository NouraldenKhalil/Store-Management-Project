<?php

namespace Database\Factories;

use App\Enums\BillStatus;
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

        // تحديد جهة الاتصال بناءً على نوع الفاتورة
        $contact = null;
        if ($type === BillType::SUPPLIER) {
            $contact = Contact::where('type', 'مورد')->inRandomOrder()->first();
        } else {
            $contact = Contact::where('type', 'زبون')->inRandomOrder()->first();
        }

        $totalValue = $this->faker->randomFloat(2, 100, 10000);

        $status = $this->faker->randomElement(BillStatus::cases());

        $paidValue = match($status) {
            BillStatus::PAID => $totalValue,
            BillStatus::NOT_PAID => 0,
            BillStatus::PARTIALLY_PAID => $this->faker->randomFloat(2, 1, $totalValue - 1),
        };

        if ($type === BillType::SUPPLIER) {
            $contact->update(['debts_value' => $totalValue - $paidValue]);
        } else {
            $contact->update(['debts_value' => -($totalValue - $paidValue)]);
        }

        return [
            'contact_id' => $contact->id,
            'type' => $type,
            'total_value' => $totalValue,
            'paid_value' => $paidValue,
            'status' => $status,
        ];
    }

    public function cal_debts($contact_id, $total_value, $paid_value, $type) {

    }
}
