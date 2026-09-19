<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * تعبئة التكاليف للبيانات القديمة (§3.2).
 *
 * (أ) products.cost_price = متوسط صافي سعر الشراء من فواتير 'مورد'
 *     Σ(qty × price − discount) / Σ qty — فقط حيث cost_price = 0.
 * (ب) bill_items.cost = products.cost_price لسطور الفواتير غير 'مورد' حيث cost IS NULL.
 * (ج) bill_return_items.cost = products.cost_price حيث cost IS NULL.
 *
 * SQL خام بلا scopes: يشمل المنتجات المحذوفة ناعماً وكل المتاجر.
 * idempotent: كل خطوة مقيّدة بشرط لا يتحقق بعد تنفيذها (cost_price = 0 / cost IS NULL).
 */
return new class extends Migration
{
    private const SUPPLIER = 'مورد';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function () {
            // (أ)
            DB::statement('
                UPDATE products p
                JOIN (
                    SELECT bi.product_id,
                           SUM(bi.quantity * bi.price - bi.discount) AS net_total,
                           SUM(bi.quantity) AS total_qty
                    FROM bill_items bi
                    JOIN bills b ON b.id = bi.bill_id
                    WHERE b.type = ?
                    GROUP BY bi.product_id
                    HAVING SUM(bi.quantity) > 0
                ) s ON s.product_id = p.id
                SET p.cost_price = s.net_total / s.total_qty
                WHERE p.cost_price = 0
            ', [self::SUPPLIER]);

            // (ب) — بعد (أ) حتى تأخذ السطور التكلفة المحسوبة للتو
            DB::statement('
                UPDATE bill_items bi
                JOIN bills b ON b.id = bi.bill_id
                JOIN products p ON p.id = bi.product_id
                SET bi.cost = p.cost_price
                WHERE b.type <> ?
                  AND bi.cost IS NULL
            ', [self::SUPPLIER]);

            // (ج)
            DB::statement('
                UPDATE bill_return_items ri
                JOIN products p ON p.id = ri.product_id
                SET ri.cost = p.cost_price
                WHERE ri.cost IS NULL
            ');
        });
    }

    /**
     * Reverse the migrations.
     *
     * لا شيء: الأعمدة نفسها تُحذف بتراجع الهجرات 01/02/04، وتصفير القيم هنا
     * كان سيمسح أيضاً ما أدخله المستخدم بعد الترقية.
     */
    public function down(): void
    {
        //
    }
};
