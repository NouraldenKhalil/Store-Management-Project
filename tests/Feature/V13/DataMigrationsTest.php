<?php

namespace Tests\Feature\V13;

use Illuminate\Support\Facades\DB;

/**
 * §1 هجرتا البيانات 07 (backfill_costs) و 08 (link_legacy_auto_payments) على بيانات "قديمة":
 * النتيجة الصحيحة + idempotent (تشغيلها مرة ثانية لا يغيّر شيئاً).
 *
 * الهجرتان DML فقط، فتُشغَّلان هنا داخل معاملة الاختبار. (الهجرة 06 تحذف عموداً — DDL
 * يُنهي المعاملة في MySQL — فلا تُختبر هنا.)
 */
class DataMigrationsTest extends V13TestCase
{
    private function runMigration(string $file): void
    {
        $migration = require database_path("migrations/{$file}");
        $migration->up();
    }

    private function insertBill(int $storeId, ?int $contactId, string $type, float $total, string $createdAt): int
    {
        return (int) DB::table('bills')->insertGetId([
            'contact_id' => $contactId,
            'type' => $type,
            'total_value' => $total,
            'created_at' => $createdAt,
            'store_id' => $storeId,
        ]);
    }

    private function insertItem(int $storeId, int $billId, int $productId, int $qty, float $price, float $discount = 0, ?float $cost = null): int
    {
        return (int) DB::table('bill_items')->insertGetId([
            'bill_id' => $billId,
            'product_id' => $productId,
            'quantity' => $qty,
            'price' => $price,
            'discount' => $discount,
            'cost' => $cost,
            'created_at' => '2026-08-01 00:00:00',
            'store_id' => $storeId,
        ]);
    }

    private function insertPayment(int $storeId, int $contactId, float $value, string $createdAt, ?int $billId = null): int
    {
        return (int) DB::table('payments')->insertGetId([
            'contact_id' => $contactId,
            'bill_id' => $billId,
            'value' => $value,
            'direction' => 'قبض',
            'created_at' => $createdAt,
            'store_id' => $storeId,
        ]);
    }

    public function test_backfill_costs_migration(): void
    {
        $store = $this->createStore();
        $s = $store->id;
        $p1 = $this->createProduct($store, ['cost_price' => 0]);
        $p2 = $this->createProduct($store, ['cost_price' => 30]);
        $p3 = $this->createProduct($store, ['cost_price' => 0]);   // لا مشتريات
        $p4 = $this->createProduct($store, ['cost_price' => 0]);
        DB::table('products')->where('id', $p4->id)->update(['deleted_at' => now()]);   // محذوف ناعماً
        $supplier = $this->createContact($store, 'مورد');
        $customer = $this->createContact($store, 'زبون');

        $purchase = $this->insertBill($s, $supplier->id, 'مورد', 0, '2026-07-01 10:00:00');
        $buy1 = $this->insertItem($s, $purchase, $p1->id, 10, 50);
        $this->insertItem($s, $purchase, $p1->id, 10, 70, 100);
        $this->insertItem($s, $purchase, $p2->id, 5, 99);
        $this->insertItem($s, $purchase, $p4->id, 2, 8);

        $sale = $this->insertBill($s, $customer->id, 'زبون خاص', 0, '2026-07-02 10:00:00');
        $saleP1 = $this->insertItem($s, $sale, $p1->id, 1, 100);
        $saleP2 = $this->insertItem($s, $sale, $p2->id, 1, 100);
        $saleP3 = $this->insertItem($s, $sale, $p3->id, 1, 100);
        $saleKnown = $this->insertItem($s, $sale, $p1->id, 1, 100, 0, 42);

        $return = (int) DB::table('bill_returns')->insertGetId([
            'bill_id' => $sale, 'contact_id' => $customer->id, 'total_value' => 200,
            'refund_method' => 'رصيد', 'created_at' => '2026-07-03 10:00:00', 'store_id' => $s,
        ]);
        $retP1 = (int) DB::table('bill_return_items')->insertGetId([
            'bill_return_id' => $return, 'product_id' => $p1->id, 'quantity' => 1, 'price' => 100,
            'cost' => null, 'created_at' => '2026-07-03 10:00:00', 'store_id' => $s,
        ]);
        $retP2 = (int) DB::table('bill_return_items')->insertGetId([
            'bill_return_id' => $return, 'product_id' => $p2->id, 'quantity' => 1, 'price' => 100,
            'cost' => 12, 'created_at' => '2026-07-03 10:00:00', 'store_id' => $s,
        ]);

        $assertState = function () use ($p1, $p2, $p3, $p4, $buy1, $saleP1, $saleP2, $saleP3, $saleKnown, $retP1, $retP2) {
            // (أ) (10×50 + 10×70 − 100) / 20 = 55 · المنتج بتكلفة غير صفرية لا يُمسّ · المحذوف مشمول
            $this->assertMoney(55, $this->costPrice($p1->id));
            $this->assertMoney(30, $this->costPrice($p2->id));
            $this->assertMoney(0, $this->costPrice($p3->id));
            $this->assertMoney(8, $this->costPrice($p4->id));

            $cost = fn (int $id) => DB::table('bill_items')->where('id', $id)->value('cost');
            // (ب) سطور البيع NULL تأخذ cost_price، والمعروفة تبقى، وسطور الشراء تبقى NULL
            $this->assertMoney(55, $cost($saleP1));
            $this->assertMoney(30, $cost($saleP2));
            $this->assertMoney(0, $cost($saleP3));
            $this->assertMoney(42, $cost($saleKnown));
            $this->assertNull($cost($buy1));

            // (ج)
            $retCost = fn (int $id) => DB::table('bill_return_items')->where('id', $id)->value('cost');
            $this->assertMoney(55, $retCost($retP1));
            $this->assertMoney(12, $retCost($retP2));
        };

        $this->runMigration('2026_09_20_100007_backfill_costs.php');
        $assertState();

        $this->runMigration('2026_09_20_100007_backfill_costs.php');
        $assertState();
    }

    public function test_link_legacy_auto_payments_migration_links_only_unambiguous_pairs(): void
    {
        $storeA = $this->createStore();
        $storeB = $this->createStore();
        $a = $storeA->id;
        $c1 = $this->createContact($storeA, 'زبون')->id;
        $c2 = $this->createContact($storeA, 'زبون')->id;
        $supplier = $this->createContact($storeA, 'مورد')->id;

        // 1) تطابق واحد-لواحد → يُربط
        $b1 = $this->insertBill($a, $c1, 'زبون خاص', 100, '2026-08-01 10:00:00');
        $p1 = $this->insertPayment($a, $c1, 100, '2026-08-01 10:00:00');

        // 2) الدفعة تطابق فاتورتين → لا ربط
        $this->insertBill($a, $c2, 'زبون خاص', 50, '2026-08-01 11:00:00');
        $this->insertBill($a, $c2, 'زبون خاص', 50, '2026-08-01 11:00:00');
        $p2 = $this->insertPayment($a, $c2, 50, '2026-08-01 11:00:00');

        // 3) دفعتان تطابقان فاتورة واحدة → لا ربط
        $this->insertBill($a, $c1, 'زبون خاص', 70, '2026-08-02 10:00:00');
        $p3 = $this->insertPayment($a, $c1, 70, '2026-08-02 10:00:00');
        $p4 = $this->insertPayment($a, $c1, 70, '2026-08-02 10:00:00');

        // 4) فاتورة لها دفعة مربوطة أصلاً → ليست مرشحة
        $b5 = $this->insertBill($a, $c1, 'زبون خاص', 30, '2026-08-03 10:00:00');
        $p5 = $this->insertPayment($a, $c1, 30, '2026-08-03 10:00:00', $b5);
        $p6 = $this->insertPayment($a, $c1, 30, '2026-08-03 10:00:00');

        // 5) فاتورة زبون عام → لا تُربط أبداً
        $this->insertBill($a, $c1, 'زبون عام', 20, '2026-08-04 10:00:00');
        $p7 = $this->insertPayment($a, $c1, 20, '2026-08-04 10:00:00');

        // 6) نفس جهة الاتصال والقيمة والتاريخ لكن متجر آخر → لا ربط
        $this->insertBill($storeB->id, $c1, 'زبون خاص', 15, '2026-08-05 10:00:00');
        $p8 = $this->insertPayment($a, $c1, 15, '2026-08-05 10:00:00');

        // 7) قيمة مختلفة → لا ربط
        $this->insertBill($a, $c1, 'زبون خاص', 99.99, '2026-08-06 10:00:00');
        $p9 = $this->insertPayment($a, $c1, 100, '2026-08-06 10:00:00');

        // 8) فرق تقريب عشري → يُربط · 9) فاتورة مورد → تُربط
        $b10 = $this->insertBill($a, $c1, 'زبون خاص', 0.1 + 0.2, '2026-08-07 10:00:00');
        $p10 = $this->insertPayment($a, $c1, 0.3, '2026-08-07 10:00:00');
        $b11 = $this->insertBill($a, $supplier, 'مورد', 500, '2026-08-08 10:00:00');
        $p11 = $this->insertPayment($a, $supplier, 500, '2026-08-08 10:00:00');

        $expected = [
            $p1 => $b1, $p2 => null, $p3 => null, $p4 => null, $p5 => $b5, $p6 => null,
            $p7 => null, $p8 => null, $p9 => null, $p10 => $b10, $p11 => $b11,
        ];
        $assertLinks = function () use ($expected) {
            foreach ($expected as $paymentId => $billId) {
                $actual = DB::table('payments')->where('id', $paymentId)->value('bill_id');
                $this->assertSame($billId, $actual === null ? null : (int) $actual, "payment {$paymentId}");
            }
        };

        $this->runMigration('2026_09_20_100008_link_legacy_auto_payments.php');
        $assertLinks();

        $this->runMigration('2026_09_20_100008_link_legacy_auto_payments.php');
        $assertLinks();
    }
}
