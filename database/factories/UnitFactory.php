<?php

namespace Database\Factories;

use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Unit>
 */
class UnitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // قائمة بالوحدات العربية الشائعة
        $arabicUnits = [
            // وحدات الوزن
            'كيلوغرام',
            'غرام',
            'طن',
            'أوقية',
            'رطل',

            // وحدات الحجم
            'لتر',
            'مللتر',
            'غالون',
            'برميل',
            'متر مكعب',

            // وحدات العدد
            'قطعة',
            'كرتون',
            'علبة',
            'كيس',
            'زوج',
            'دزينة',

            // وحدات الطول
            'متر',
            'سنتيمتر',
            'قدم',
            'ياردة',

            // وحدات أخرى
            'عبوة',
            'رزمة',
            'لفة',
            'مكعب',
            'زجاجة',
            'علبة صفيح'
        ];

        $symbols = [
            '@',
            '#',
            '$',
            '%',
            '^',
            '&',
            '*',
            '(',
            ')',
            '-',
            '_',
            '=',
            '+',
            '}',
            '{',
            '?',
            '<',
            '>',
            '[',
            ']',
            '/',
            '|',
        ];

        return [
            'name' => $this->faker->unique()->randomElement($arabicUnits),
            'symbol' => $this->faker->unique()->randomElement($symbols),
            'store_id' => rand(1, 10),
        ];
    }
}
