<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * §2.3 — ضبط products.cost_price على صافي سعر الوحدة في **أحدث سطر شراء** للمنتج،
 * بديلاً عن المتوسط المرجّح الذي كتبته 1.3.
 *
 *   unit_net = (quantity × price − discount) / quantity
 *   «أحدث» = أكبر bills.created_at، ثم أكبر bills.id، ثم أكبر bill_items.id
 *            (الأخير يفصل بين سطرين لنفس المنتج داخل الفاتورة الواحدة).
 *
 * المنتج بلا أي سطر شراء لا يُمسّ (تبقى تكلفته اليدوية).
 *
 * التنفيذ بـ PHP لا بـ `UPDATE … (subquery)`:
 *   (أ) §0 يمنع أي UPDATE/DELETE تقرأ subquery فيه من الجدول نفسه (MySQL 1093)،
 *   (ب) الترتيب المركّب (created_at, id, id) لا يُعبَّر عنه بـ MAX() وحده.
 * القراءة بـ DB::table (بلا global scopes) فتشمل كل المتاجر والمنتجات المحذوفة ناعماً.
 *
 * idempotent: يُعاد الحساب من نفس المصدر في كل تشغيل، فالنتيجة واحدة دائماً.
 */
return new class extends Migration
{
    private const SUPPLIER = 'مورد';

    private const CHUNK = 500;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function () {
            // ترتيب تصاعدي: آخر صف يصل لكل منتج هو أحدث سطر شراء له، فيطغى على ما قبله.
            $costs = [];
            $rows = DB::table('bill_items')
                ->join('bills', 'bills.id', '=', 'bill_items.bill_id')
                ->where('bills.type', self::SUPPLIER)
                ->where('bill_items.quantity', '>', 0)
                ->orderBy('bills.created_at')
                ->orderBy('bills.id')
                ->orderBy('bill_items.id')
                ->select([
                    'bill_items.product_id',
                    'bill_items.quantity',
                    'bill_items.price',
                    'bill_items.discount',
                ])
                ->cursor();

            foreach ($rows as $row) {
                $quantity = (int) $row->quantity;
                if ($quantity <= 0) {
                    continue;
                }

                $costs[(int) $row->product_id] =
                    ($quantity * (float) $row->price - (float) $row->discount) / $quantity;
            }

            if ($costs === []) {
                return;
            }

            // تجميع المنتجات ذات التكلفة نفسها في عبارة واحدة.
            // مفتاح التجميع تمثيل دقيق للعدد (var_export يستعمل serialize_precision).
            $groups = [];
            foreach ($costs as $productId => $cost) {
                $key = var_export($cost, true);
                $groups[$key]['cost'] = $cost;
                $groups[$key]['ids'][] = $productId;
            }

            foreach ($groups as $group) {
                foreach (array_chunk($group['ids'], self::CHUNK) as $ids) {
                    DB::table('products')
                        ->whereIn('id', $ids)
                        ->update(['cost_price' => $group['cost']]);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * لا شيء: المتوسطات المرجّحة القديمة لا يمكن استرجاعها بعد الاستبدال (§2.3).
     */
    public function down(): void
    {
        //
    }
};
