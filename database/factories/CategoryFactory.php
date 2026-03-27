<?php

namespace Database\Factories;

use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Category>
 */
class CategoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // قائمة بأسماء الفئات العربية الشائعة
        $arabicCategories = [
            // إلكترونيات
            'إلكترونيات',
            'هواتف ذكية',
            'حواسيب محمولة',
            'أجهزة لوحية',
            'سماعات',
            'شواحن',

            // ملابس
            'ملابس رجالية',
            'ملابس نسائية',
            'ملابس أطفال',
            'أحذية',
            'حقائب',
            'إكسسوارات',

            // منزلية
            'أثاث',
            'أدوات مطبخ',
            'أجهزة كهربائية',
            'ديكور',
            'سجاد',
            'ستائر',

            // غذائية
            'معلبات',
            'مشروبات',
            'حلويات',
            'مكسرات',
            'بهارات',
            'زيوت',

            // أخرى
            'كتب',
            'ألعاب',
            'رياضة',
            'سيارات',
            'بناء',
            'صيدلية'
        ];

        return [
            'store_id' => rand(1, 10),
            'name' => $this->faker->unique()->randomElement($arabicCategories),
        ];
    }
}
