<?php

namespace Tests\Feature\V13;

use Illuminate\Support\Facades\DB;

/**
 * §2.1 · §0.3 · §3.1 · §3.2 (سطر البيع) · §3.5 — إنشاء فاتورة بحسم لكل سطر.
 */
class InvoiceCreateTest extends V13TestCase
{
    public function test_private_customer_invoice_with_line_discount_updates_total_balance_stock_and_cost_snapshot(): void
    {
        $store = $this->createStore();
        $p1 = $this->createProduct($store, ['quantity' => 10, 'price' => 150, 'cost_price' => 90]);
        $p2 = $this->createProduct($store, ['quantity' => 5, 'price' => 20, 'cost_price' => 12.5]);
        $customer = $this->createContact($store, 'زبون');

        $response = $this->asStore($store)->postJson('/api/bill/store', [
            'type' => 'زبون خاص',
            'contact_id' => $customer->id,
            'paid' => 0,
            'created_at' => '2026-09-10 10:00:00',
            'note' => 'ملاحظة وقت الإنشاء',
            'items' => [
                ['product_id' => $p1->id, 'quantity' => 2, 'price' => 150, 'discount' => 10],
                ['product_id' => $p2->id, 'quantity' => 3, 'price' => 20],
            ],
        ]);

        $response->assertStatus(201)->assertJson(['success' => true, 'message' => 'تم إضافة الفاتورة بنجاح']);

        $billId = (int) DB::table('bills')->where('store_id', $store->id)->value('id');
        $bill = $this->bill($billId);

        // (2×150 − 10) + (3×20 − 0) = 350
        $this->assertMoney(350, $bill->total_value);
        // §3.5: الملاحظة تُحفظ عند الإنشاء
        $this->assertSame('ملاحظة وقت الإنشاء', $bill->note);
        $this->assertSame('2026-09-10 10:00:00', (string) $bill->created_at);

        // زبون خاص غير مدفوعة: debts_value −= total
        $this->assertMoney(-350, $this->balance($customer->id));
        $this->assertSame(0, DB::table('payments')->count());

        $this->assertSame(8, $this->stock($p1->id));
        $this->assertSame(2, $this->stock($p2->id));

        $items = $this->billItems($billId);
        $this->assertCount(2, $items);
        $this->assertMoney(10, $items[0]->discount);
        $this->assertMoney(90, $items[0]->cost);      // تكلفة الوحدة لحظة البيع
        $this->assertMoney(0, $items[1]->discount);
        $this->assertMoney(12.5, $items[1]->cost);

        // تغيير تكلفة المنتج لاحقاً لا يغيّر لقطة التكلفة على السطر
        DB::table('products')->where('id', $p1->id)->update(['cost_price' => 999]);

        $show = $this->asStore($store)->getJson("/api/bill/{$billId}");
        $show->assertOk()
            ->assertJsonPath('data.bill.paid', false)
            ->assertJsonPath('data.bill.note', 'ملاحظة وقت الإنشاء')
            ->assertJsonMissingPath('data.bill.returns')
            ->assertJsonMissingPath('data.bill.returned_quantities');
        $this->assertMoney(350, $show->json('data.bill.total_value'));
        $this->assertMoney(10, $show->json('data.bill.bill_items.0.discount'));
        $this->assertMoney(90, $show->json('data.bill.bill_items.0.cost'));
        $this->assertMoney(0, $show->json('data.bill.bill_items.1.discount'));
        $this->assertMoney(12.5, $show->json('data.bill.bill_items.1.cost'));
    }

    public function test_paid_private_customer_invoice_creates_linked_payment_and_leaves_balance(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10, 'cost_price' => 40]);
        $customer = $this->createContact($store, 'زبون');

        $billId = $this->createBillViaApi($store, 'زبون خاص', $customer->id, [
            ['product_id' => $product->id, 'quantity' => 4, 'price' => 50, 'discount' => 20],
        ], paid: 1);

        $this->assertMoney(0, $this->balance($customer->id));
        $payment = DB::table('payments')->where('bill_id', $billId)->first();
        $this->assertNotNull($payment, 'paid invoice must have a payment linked by bill_id');
        $this->assertMoney(180, $payment->value);          // الدفعة التلقائية تشمل الحسم
        $this->assertSame('قبض', $payment->direction);
        $this->assertSame($customer->id, (int) $payment->contact_id);

        $this->asStore($store)->getJson("/api/bill/{$billId}")
            ->assertOk()
            ->assertJsonPath('data.bill.paid', true);

        $list = $this->asStore($store)->getJson('/api/bill')->assertOk();
        $this->assertTrue($list->json('data.bills.0.paid'));
    }

    public function test_public_customer_invoice_with_discount_has_no_balance_or_payment_and_note_is_saved(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 3, 'cost_price' => 7]);

        $billId = $this->createBillViaApi($store, 'زبون عام', null, [
            ['product_id' => $product->id, 'quantity' => 2, 'price' => 10, 'discount' => 5],
        ], paid: 1, note: 'زبون عابر');

        $bill = $this->bill($billId);
        $this->assertMoney(15, $bill->total_value);
        $this->assertSame('زبون عابر', $bill->note);
        $this->assertNull($bill->contact_id);
        $this->assertSame(1, $this->stock($product->id));
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertMoney(7, $this->billItems($billId)[0]->cost);
    }

    public function test_discount_above_line_gross_is_rejected(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);
        $customer = $this->createContact($store, 'زبون');

        $response = $this->asStore($store)->postJson('/api/bill/store', [
            'type' => 'زبون خاص',
            'contact_id' => $customer->id,
            'paid' => 0,
            'created_at' => '2026-09-10 10:00:00',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'price' => 10, 'discount' => 20.5],
            ],
        ]);

        $this->assertApiError($response, 422);
        $this->assertSame(0, DB::table('bills')->count());
        $this->assertSame(10, $this->stock($product->id));
        $this->assertMoney(0, $this->balance($customer->id));
    }

    public function test_negative_discount_is_rejected(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);

        $response = $this->asStore($store)->postJson('/api/bill/store', [
            'type' => 'زبون عام',
            'paid' => 1,
            'created_at' => '2026-09-10 10:00:00',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'price' => 10, 'discount' => -1],
            ],
        ]);

        $this->assertApiError($response, 422);
        $this->assertSame(0, DB::table('bills')->count());
    }

    public function test_private_customer_invoice_rejects_quantity_above_stock_summed_over_lines(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 3]);
        $customer = $this->createContact($store, 'زبون');

        $response = $this->asStore($store)->postJson('/api/bill/store', [
            'type' => 'زبون خاص',
            'contact_id' => $customer->id,
            'paid' => 0,
            'created_at' => '2026-09-10 10:00:00',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'price' => 10],
                ['product_id' => $product->id, 'quantity' => 2, 'price' => 10],
            ],
        ]);

        $this->assertApiError($response, 422, "الكمية الموجودة لديك من المنتج {$product->name} غير كافية");
        $this->assertSame(3, $this->stock($product->id));
    }
}
