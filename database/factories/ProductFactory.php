<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Store;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // أسماء منتجات عربية شائعة
        $arabicProducts = [
            'أرز بسمتي', 'أرز مصري', 'أرز أمريكي',
            'سكر ناعم', 'سكر خشن', 'سكر مكعبات',
            'شاي ليبتون', 'شاي أحمد', 'شاي الأخوين',
            'قهوة تركية', 'قهوة عربية', 'قهوة نسكافيه',
            'زيت زيتون', 'زيت دوار الشمس', 'زيت ذرة',
            'معجون طماطم', 'معجون فلفل', 'معجون ثوم',
            'حليب طازج', 'حليب مجفف', 'حليب مكثف',
            'دقيق قمح', 'دقيق ذرة', 'دقيق أرز',
            'عسل طبيعي', 'عسل سدر', 'عسل زهور',
            'تمر مجدول', 'تمر خلاص', 'تمر سكري',
            'ماء معدن', 'ماء غازي', 'عصير برتقال',
            'عصير تفاح', 'عصير مانجو', 'بسكويت شوكولاتة',
            'بسكويت فانيلا', 'بسكويت زبدة', 'شامبو ناعم',
            'شامبو للشعر الجاف', 'شامبو للشعر الدهني', 'صابون طبيعي',
            'صابون غسيل', 'صابون الوجه', 'منظف أرضيات',
            'منظف زجاج', 'منظف مطابخ', 'ورق طباعة',
            'ورق نسخ', 'ورق مقوى', 'قلم حبر',
            'قلم رصاص', 'قلم علامات', 'دفتر ملاحظات',
            'دفتر رسم', 'دفتر حسابات', 'شاحن موبايل',
            'شاحن لاب توب', 'كابل بيانات', 'سماعات أذن',
            'سماعات رأس', 'ماوس كمبيوتر', 'لوحة مفاتيح',
            'بطارية موبايل', 'حافظة موبايل', 'زجاج حماية',
            'مناديل ورقية', 'مناديل مبللة', 'معطر جو',
            'مبيد حشري', 'ملمع أثاث', 'مبيض ملابس',
            'مطهر يدين', 'جل استحمام', 'معجون أسنان',
            'فرشاة أسنان', 'خيط أسنان', 'مقلمة',
            'مشبك ورق', 'دباسة', 'مقص',
            'مسطرة', 'براية', 'ممحاة',
            'ملصقات', 'أظرف', 'دبابيس مكتب',
            'شريط لاصق', 'غراء', 'علبة حفظ'
        ];

        // أوصاف عربية للمنتجات
        $arabicDescriptions = [
            'منتج عالي الجودة',
            'طازج ومضمون',
            'من أفضل الأنواع',
            'مستورد من الخارج',
            'صنع محلي',
            'مناسب لجميع الأغراض',
            'صحي وطبيعي',
            'عالي الجودة',
            'معتمد من الهيئات الصحية',
            'سريع التحضير',
            'ذو نكهة مميزة',
            'اقتصادي وسعره مناسب',
            'يدوم لفترة طويلة',
            'سهل الاستخدام',
            'آمن على الصحة'
        ];

        // أسماء صور افتراضية (يمكن تغييرها لصور حقيقية)
        $images = [
            'product_images/product1.jpg',
            'product_images/product2.jpg',
            'product_images/product3.jpg',
            null, // بعض المنتجات بدون صور
        ];

        $categories = Category::all();

        $units = Unit::all();

        return [
            'name' => $this->faker->randomElement($arabicProducts),
            'description' => $this->faker->optional(0.8)->randomElement($arabicDescriptions),
            'image' => $this->faker->optional(0.7)->randomElement($images),
            'quantity' => $this->faker->randomNumber(4),
            'price' => $this->faker->randomFloat(2, 1, 500),
            'category_id' => $this->faker->randomElement($categories)->id,
            'unit_id' => $this->faker->randomElement($units)->id,
            'store_id' => rand(1, 10),
        ];
    }
}
