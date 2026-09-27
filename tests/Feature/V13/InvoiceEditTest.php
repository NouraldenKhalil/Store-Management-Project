<?php

namespace Tests\Feature\V13;

use Illuminate\Support\Facades\DB;

/**
 * §2.2 · §3.3 — تعديل الفاتورة بفرق المخزون والرصيد.
 */
class InvoiceEditTest extends V13TestCase
{
    public function test_unpaid_private_customer_edit_applies_stock_and_balance_deltas_and_keeps_old_costs(): void
    {
        $store = $this->createStore();
        $p1 = $this->createProduct($store, ['quantity' => 10, 'price' => 150, 'cost_price' => 90]);
        $p2 = $this->createProduct($store, ['quantity' => 5, 'price' => 20, 'cost_price' => 12]);
        $p3 = $this->createProduct($store, ['quantity' => 7, 'price' => 40, 'cost_price' => 30]);
        $customer = $this->createContact($store, 'زبون');

        $billId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $p1->id, 'quantity' => 2, 'price' => 150],
            ['product_id' => $p2->id, 'quantity' => 1, 'price' => 20],
        ], note: 'قبل التعديل');

        $this->assertMoney(-320, $this->balance($customer->id));
        $this->assertSame(8, $this->stock($p1->id));
        $this->assertSame(4, $this->stock($p2->id));

        // تكلفة المنتج تتغيّر بعد البيع — السطر القديم يحتفظ بتكلفته
        DB::table('products')->where('id', $p1->id)->update(['cost_price' => 100]);

        $response = $this->asStore($store)->postJson("/api/bill/{$billId}", [
            'created_at' => '2026-09-11 12:00:00',
            'note' => 'بعد التعديل',
            'items' => [
                ['product_id' => $p1->id, 'quantity' => 5, 'price' => 150, 'discount' => 50],
                ['product_id' => $p3->id, 'quantity' => 2, 'price' => 40],
            ],
        ]);
        $response->assertOk()->assertJson(['success' => true, 'message' => 'تم تعديل الفاتورة بنجاح']);

        // (5×150 − 50) + 2×40 = 780 → الفرق 460 → debts −= 460
        $bill = $this->bill($billId);
        $this->assertMoney(780, $bill->total_value);
        $this->assertSame('بعد التعديل', $bill->note);
        $this->assertSame('2026-09-11 12:00:00', (string) $bill->created_at);
        $this->assertMoney(-780, $this->balance($customer->id));

        // بيع: stock += old − new
        $this->assertSame(5, $this->stock($p1->id));   // 8 + (2 − 5)
        $this->assertSame(5, $this->stock($p2->id));   // 4 + (1 − 0)
        $this->assertSame(5, $this->stock($p3->id));   // 7 + (0 − 2)

        $items = $this->billItems($billId);
        $this->assertCount(2, $items);
        $this->assertSame($p1->id, (int) $items[0]->product_id);
        $this->assertMoney(50, $items[0]->discount);
        $this->assertMoney(90, $items[0]->cost);   // المنتج الموجود سابقاً يحتفظ بالتكلفة القديمة
        $this->assertSame($p3->id, (int) $items[1]->product_id);
        $this->assertMoney(30, $items[1]->cost);   // المنتج الجديد يأخذ cost_price الحالي

        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_edit_decreasing_total_returns_difference_to_balance(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10, 'cost_price' => 5]);
        $customer = $this->createContact($store, 'زبون', ['debts_value' => -1000]);

        $billId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 4, 'price' => 100],
        ]);
        $this->assertMoney(-1400, $this->balance($customer->id));

        $this->asStore($store)->postJson("/api/bill/{$billId}", [
            'created_at' => '2026-09-10 10:00:00',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => 100]],
        ])->assertOk();

        $this->assertMoney(-1100, $this->balance($customer->id));
        $this->assertSame(9, $this->stock($product->id));
    }

    public function test_paid_invoice_edit_updates_linked_payment_and_leaves_balance(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10, 'cost_price' => 60]);
        $customer = $this->createContact($store, 'زبون', ['debts_value' => -50]);

        $billId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 100],
        ], paid: 1);
        $paymentId = (int) DB::table('payments')->where('bill_id', $billId)->value('id');
        $this->assertGreaterThan(0, $paymentId);

        $this->asStore($store)->postJson("/api/bill/{$billId}", [
            'created_at' => '2026-09-15 08:30:00',
            'items' => [['product_id' => $product->id, 'quantity' => 3, 'price' => 100, 'discount' => 15]],
            // غير قابلة للتعديل — تُهمل
            'type' => 'زبون عام',
            'paid' => 0,
        ])->assertOk();

        $payment = DB::table('payments')->where('id', $paymentId)->first();
        $this->assertMoney(285, $payment->value);
        $this->assertSame('2026-09-15 08:30:00', (string) $payment->created_at);
        $this->assertSame($billId, (int) $payment->bill_id);
        $this->assertSame(1, DB::table('payments')->count());

        $this->assertMoney(-50, $this->balance($customer->id));
        $this->assertSame('زبون خاص', $this->bill($billId)->type);
        $this->assertMoney(285, $this->bill($billId)->total_value);
        $this->assertSame(7, $this->stock($product->id));
    }

    public function test_edit_rejected_when_stock_would_go_negative_and_nothing_changes(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 3, 'cost_price' => 10]);
        $customer = $this->createContact($store, 'زبون');

        $billId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 20],
        ], note: 'أصلية');
        $this->assertSame(1, $this->stock($product->id));

        $response = $this->asStore($store)->postJson("/api/bill/{$billId}", [
            'created_at' => '2026-09-10 10:00:00',
            'note' => 'يجب ألا تُحفظ',
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'price' => 20]],
        ]);

        $this->assertApiError($response, 422, "الكمية الموجودة لديك من المنتج {$product->name} غير كافية");

        // المعاملة تتراجع بالكامل
        $this->assertSame(1, $this->stock($product->id));
        $this->assertMoney(-40, $this->balance($customer->id));
        $this->assertMoney(40, $this->bill($billId)->total_value);
        $this->assertSame('أصلية', $this->bill($billId)->note);
        $items = $this->billItems($billId);
        $this->assertCount(1, $items);
        $this->assertSame(2, (int) $items[0]->quantity);
    }

    public function test_supplier_edit_increase_recomputes_cost_from_the_edited_line(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');

        $billId = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 60],
        ]);
        $this->assertMoney(60, $this->costPrice($product->id));
        $this->assertMoney(600, $this->balance($supplier->id));

        $this->asStore($store)->postJson("/api/bill/{$billId}", [
            'created_at' => '2026-09-10 10:00:00',
            'items' => [['product_id' => $product->id, 'quantity' => 15, 'price' => 80]],
        ])->assertOk();

        // §2.1 (1.4.0): السطر صار 15×80 وهو أحدث شراء باقٍ → التكلفة = 80 (لا متوسط على Δ)
        $this->assertMoney(80, $this->costPrice($product->id));
        $this->assertSame(15, $this->stock($product->id));
        // مورد: debts += (1200 − 600)
        $this->assertMoney(1200, $this->balance($supplier->id));
        $this->assertNull($this->billItems($billId)[0]->cost);
    }

    public function test_supplier_edit_decrease_recomputes_cost_and_rejects_negative_stock(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 0, 'cost_price' => 0]);
        $supplier = $this->createContact($store, 'مورد');
        $customer = $this->createContact($store, 'زبون');

        $billId = $this->createBillViaApi($store, 'مورد', $supplier->id, [
            ['product_id' => $product->id, 'quantity' => 10, 'price' => 50],
        ]);

        // إنقاص الشراء من 10 إلى 6: مسموح (المخزون 10 → 6)
        $this->asStore($store)->postJson("/api/bill/{$billId}", [
            'created_at' => '2026-09-10 10:00:00',
            'items' => [['product_id' => $product->id, 'quantity' => 6, 'price' => 70]],
        ])->assertOk();
        $this->assertSame(6, $this->stock($product->id));
        // §2.1 (1.4.0): التكلفة تُقرأ من السطر بعد التعديل مهما كان اتجاه التغيير
        $this->assertMoney(70, $this->costPrice($product->id));
        $this->assertMoney(420, $this->balance($supplier->id));

        // بيع 5 → المخزون 1، ثم إنقاص الشراء إلى 2 يجعل المخزون 1 + (2 − 6) = −3 → رفض
        $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 5, 'price' => 90],
        ]);
        $this->assertSame(1, $this->stock($product->id));

        $response = $this->asStore($store)->postJson("/api/bill/{$billId}", [
            'created_at' => '2026-09-10 10:00:00',
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'price' => 70]],
        ]);
        $this->assertApiError($response, 422, "الكمية الموجودة لديك من المنتج {$product->name} غير كافية");
        $this->assertSame(1, $this->stock($product->id));
        $this->assertMoney(420, $this->balance($supplier->id));
    }

    public function test_public_customer_edit_changes_stock_only(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10, 'cost_price' => 3]);

        $billId = $this->createBillViaApi($store, 'زبون عام', null, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 10],
        ], paid: 1);

        $this->asStore($store)->postJson("/api/bill/{$billId}", [
            'created_at' => '2026-09-10 10:00:00',
            'items' => [['product_id' => $product->id, 'quantity' => 4, 'price' => 10, 'discount' => 5]],
        ])->assertOk();

        $this->assertSame(6, $this->stock($product->id));
        $this->assertMoney(35, $this->bill($billId)->total_value);
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_soft_deleted_product_already_on_the_bill_can_be_edited_but_not_added(): void
    {
        $store = $this->createStore();
        $kept = $this->createProduct($store, ['quantity' => 10, 'cost_price' => 4]);
        $deletedLater = $this->createProduct($store, ['quantity' => 10, 'cost_price' => 6]);
        $alreadyDeleted = $this->createProduct($store, ['quantity' => 10]);
        $customer = $this->createContact($store, 'زبون');

        $billId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $kept->id, 'quantity' => 1, 'price' => 10],
            ['product_id' => $deletedLater->id, 'quantity' => 2, 'price' => 10],
        ]);
        DB::table('products')->whereIn('id', [$deletedLater->id, $alreadyDeleted->id])->update(['deleted_at' => now()]);

        // المنتج المحذوف الموجود في الفاتورة: تعديل كميته مسموح
        $this->asStore($store)->postJson("/api/bill/{$billId}", [
            'created_at' => '2026-09-10 10:00:00',
            'items' => [
                ['product_id' => $kept->id, 'quantity' => 1, 'price' => 10],
                ['product_id' => $deletedLater->id, 'quantity' => 1, 'price' => 10],
            ],
        ])->assertOk();
        $this->assertSame(9, $this->stock($deletedLater->id));
        $this->assertMoney(-20, $this->balance($customer->id));

        // GET يعرض المنتج المحذوف ناعماً
        $this->asStore($store)->getJson("/api/bill/{$billId}")
            ->assertOk()
            ->assertJsonPath('data.bill.bill_items.1.product.id', $deletedLater->id);

        // منتج محذوف ليس في الفاتورة: رفض
        $response = $this->asStore($store)->postJson("/api/bill/{$billId}", [
            'created_at' => '2026-09-10 10:00:00',
            'items' => [
                ['product_id' => $kept->id, 'quantity' => 1, 'price' => 10],
                ['product_id' => $alreadyDeleted->id, 'quantity' => 1, 'price' => 10],
            ],
        ]);
        $this->assertApiError($response, 422);
        $this->assertSame(10, $this->stock($alreadyDeleted->id));
        $this->assertCount(2, $this->billItems($billId));
    }

    public function test_edit_validates_items_and_date(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);

        $billId = $this->createBillViaApi($store, 'زبون عام', null, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 10],
        ], paid: 1);

        $invalid = [
            ['items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => 10]]],               // بلا تاريخ
            ['created_at' => '2026-09-10 10:00:00', 'items' => []],                                     // بلا سطور
            ['created_at' => '2026-09-10 10:00:00', 'items' => [['product_id' => $product->id, 'quantity' => 0, 'price' => 10]]],
            ['created_at' => '2026-09-10 10:00:00', 'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => 10, 'discount' => 11]]],
            ['created_at' => '2026-09-10 10:00:00', 'items' => [['product_id' => 999999, 'quantity' => 1, 'price' => 10]]],
        ];
        foreach ($invalid as $payload) {
            $this->assertApiError($this->asStore($store)->postJson("/api/bill/{$billId}", $payload), 422);
        }

        $this->assertSame(9, $this->stock($product->id));
        $this->assertMoney(10, $this->bill($billId)->total_value);
    }

    public function test_note_is_kept_when_edit_omits_it(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);

        $billId = $this->createBillViaApi($store, 'زبون عام', null, [
            ['product_id' => $product->id, 'quantity' => 1, 'price' => 10],
        ], paid: 1, note: 'تبقى');

        $this->asStore($store)->postJson("/api/bill/{$billId}", [
            'created_at' => '2026-09-10 10:00:00',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => 12]],
        ])->assertOk();

        $this->assertSame('تبقى', $this->bill($billId)->note);
    }
}
