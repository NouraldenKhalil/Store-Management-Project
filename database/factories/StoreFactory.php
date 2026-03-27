<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Model>
 */
class StoreFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {

        // أسماء عربية
        $arabicNames = [
            // أسماء رجالية
            'محمد أحمد', 'علي حسن', 'أحمد محمود', 'محمود علي', 'خالد سعيد',
            'سامي راشد', 'حسين عمر', 'طارق ناصر', 'عمر خالد', 'ناصر محمد',
            'ياسر كمال', 'بسام فارس', 'وليد نزار', 'فارس عماد', 'رياض صلاح',
            'صلاح الدين', 'عبد الله', 'عبد الرحمن', 'عبد العزيز', 'عبد المجيد',
            'مصطفى سليم', 'سليم أنور', 'أنور عدنان', 'عدنان باسل', 'باسل رامي',
            'رامي وسام', 'وسام حاتم', 'حاتم زياد', 'زياد معن', 'معن عادل',
            'عادل نهاد', 'نهاد غسان', 'غسان ماهر', 'ماهر وليد', 'وليد ربيع',
            'ربيع هشام', 'هشام منذر', 'منذر جلال', 'جلال أيمن', 'أيمن حازم',
            'حازم عمرو', 'عمرو عاصم', 'عاصم بدر', 'بدر توفيق', 'توفيق صبري',
            'صبري فهمي', 'فهمي رفعت', 'رفعت سعد', 'سعد كريم', 'كريم مؤمن',
            'مؤمن نعيم', 'نعيم حكيم', 'حكيم سفيان', 'سفيان جمال', 'جمال شاكر',
            'شاكر موفق', 'موفق نوري', 'نوري عثمان', 'عثمان حمدي', 'حمدي عرفان',
            'عرفان لؤي', 'لؤي ضياء', 'ضياء قصي', 'قصي فراس', 'فراس باسم',
            'باسم ناجي', 'ناجي قيس', 'قيس غالب', 'غالب أنس', 'أنس طلال',
            'طلال أكرم', 'أكرم عمار', 'عمار غياث', 'غياث حيدر', 'حيدر فاروق',
            'فاروق صالح', 'صالح برهان', 'برهان سلطان', 'سلطان مراد', 'مراد جودت',
            'جودت رشيد', 'رشيد واصف', 'واصف صباح', 'صباح ظافر', 'ظافر نصر',
            'نصر مؤيد', 'مؤيد ماهود', 'ماهود عدي', 'عدي جبران', 'جبران زهير',
        ];

        // أسماء محلات
        $storeNames = [
            'متجر النور', 'سوق الخير', 'محل الأصالة', 'متجر الأمانة',
            'سوق الخضار الطازج', 'محل الإلكترونيات', 'متجر الملابس',
            'سوق الأدوات المنزلية', 'محل المواد الغذائية', 'متجر الأثاث'
        ];
        return [
            'name' => $this->faker->unique()->randomElement($storeNames),
            'email' => $this->faker->unique()->safeEmail(),
            'password' => Hash::make('password'),
            'phone_number' => $this->generateSaudiPhoneNumber(),
            'owner_name' => $this->faker->randomElement($arabicNames),
            'expire_date' => $this->faker->date(),
        ];
    }

    private function generateSaudiPhoneNumber(): string
    {
        $prefixes = ['093', '094', '095', '096', '098', '099'];
        $prefix = $this->faker->randomElement($prefixes);
        $number = '';

        for ($i = 0; $i < 7; $i++) {
            $number .= $this->faker->randomDigit();
        }

        return $prefix . $number;
    }
}
