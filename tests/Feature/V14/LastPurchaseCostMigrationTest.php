<?php

namespace Tests\Feature\V14;

use Illuminate\Support\Facades\DB;

/**
 * §2.3 — هجرة `set_cost_price_from_last_purchase` على بيانات مصطنعة "قديمة":
 * النتيجة الصحيحة + idempotent (تشغيلها مرة ثانية لا يغيّر شيئاً).
 *
 * الهجرة DML فقط فتُشغَّل هنا داخل معاملة الاختبار (نفس أسلوب DataMigrationsTest في 1.3).
 */
class LastPurchaseCostMigrationTest extends V14TestCase
{
    private const MIGRATION = '2026_09_24_100002_set_cost_price_from_last_purchase.php';

    /** الحالة 7 من §5 */
    public function test_migration_sets_cost_price_from_the_last_purchase(): void
    {
        $store = $this->createStore();
        $s = $store->id;
        $supplier = $this->createContact($store, 'مورد');
        $customer = $this->createContact($store, 'زبون');

        // منتجاتها كلها تبدأ بتكلفة "متوسط قديم" مختلفة عن النتيجة المنتظرة
        $twoBills = $this->createProduct($store, ['cost_price' => 55]);
        $twoLines = $this->createProduct($store, ['cost_price' => 15]);
        $noPurchase = $this->createProduct($store, ['cost_price' => 33]);
        $softDeleted = $this->createProduct($store, ['cost_price' => 1]);
        $saleOnly = $this->createProduct($store, ['cost_price' => 9]);
        $sameMoment = $this->createProduct($store, ['cost_price' => 0]);
        DB::table('products')->where('id', $softDeleted->id)->update(['deleted_at' => now()]);

        // فاتورتا شراء بتاريخين: الأحدث هي المعتمدة — unit_net = (5×80 − 50) / 5 = 70
        $older = $this->insertBill($s, $supplier->id, 'مورد', '2026-07-01 10:00:00');
        $this->insertItem($s, $older, $twoBills->id, 10, 50);
        $newer = $this->insertBill($s, $supplier->id, 'مورد', '2026-07-05 10:00:00');
        $this->insertItem($s, $newer, $twoBills->id, 5, 80, 50);

        // سطران لنفس المنتج داخل فاتورة واحدة: الأخير (أكبر bill_items.id)
        $this->insertItem($s, $older, $twoLines->id, 10, 10);
        $this->insertItem($s, $older, $twoLines->id, 10, 20);

        // منتج محذوف ناعماً مشمول
        $this->insertItem($s, $older, $softDeleted->id, 2, 8);

        // سطر بيع فقط: لا يُعتبر شراءً
        $sale = $this->insertBill($s, $customer->id, 'زبون خاص', '2026-07-09 10:00:00');
        $this->insertItem($s, $sale, $saleOnly->id, 1, 400);

        // تاريخان متساويان: الفاتورة ذات المعرّف الأكبر تفوز
        $tieA = $this->insertBill($s, $supplier->id, 'مورد', '2026-07-08 12:00:00');
        $this->insertItem($s, $tieA, $sameMoment->id, 1, 111);
        $tieB = $this->insertBill($s, $supplier->id, 'مورد', '2026-07-08 12:00:00');
        $this->insertItem($s, $tieB, $sameMoment->id, 1, 222);
        $this->assertGreaterThan($tieA, $tieB);

        $assertState = function () use ($twoBills, $twoLines, $noPurchase, $softDeleted, $saleOnly, $sameMoment) {
            $this->assertMoney(70, $this->costPrice($twoBills->id));
            $this->assertMoney(20, $this->costPrice($twoLines->id));
            $this->assertMoney(8, $this->costPrice($softDeleted->id));
            $this->assertMoney(222, $this->costPrice($sameMoment->id));
            // بلا أي شراء: القيمة اليدوية تبقى
            $this->assertMoney(33, $this->costPrice($noPurchase->id));
            $this->assertMoney(9, $this->costPrice($saleOnly->id));
        };

        $this->runMigration();
        $assertState();

        // idempotent
        $this->runMigration();
        $assertState();
    }

    public function test_migration_does_nothing_without_purchases(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['cost_price' => 7.25]);

        $this->runMigration();

        $this->assertMoney(7.25, $this->costPrice($product->id));
    }

    private function runMigration(): void
    {
        $migration = require database_path('migrations/' . self::MIGRATION);
        $migration->up();
    }

    private function insertBill(int $storeId, ?int $contactId, string $type, string $createdAt): int
    {
        return (int) DB::table('bills')->insertGetId([
            'contact_id' => $contactId,
            'type' => $type,
            'total_value' => 0,
            'created_at' => $createdAt,
            'store_id' => $storeId,
        ]);
    }

    private function insertItem(int $storeId, int $billId, int $productId, int $qty, float $price, float $discount = 0): int
    {
        return (int) DB::table('bill_items')->insertGetId([
            'bill_id' => $billId,
            'product_id' => $productId,
            'quantity' => $qty,
            'price' => $price,
            'discount' => $discount,
            'cost' => null,
            'created_at' => '2026-07-01 00:00:00',
            'store_id' => $storeId,
        ]);
    }
}
