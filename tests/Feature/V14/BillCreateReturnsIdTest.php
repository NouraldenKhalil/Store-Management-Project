<?php

namespace Tests\Feature\V14;

use Illuminate\Support\Facades\DB;

/**
 * `POST /bill/store` يعيد رقم الفاتورة المُنشأة — يطبعه الكاشير على الإيصال
 * (§3.4 من مواصفات 1.4).
 */
class BillCreateReturnsIdTest extends V14TestCase
{
    public function test_store_bill_returns_the_created_bill_id(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10, 'price' => 100]);

        $response = $this->asStore($store)->postJson('/api/bill/store', [
            'type' => 'زبون عام',
            'paid' => 0,
            'created_at' => now()->format('Y-m-d H:i:s'),
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'price' => 100],
            ],
        ]);

        $response->assertStatus(201)->assertJsonStructure(['data' => ['bill_id']]);

        $billId = $response->json('data.bill_id');
        $this->assertIsInt($billId);

        // الرقم المُعاد يخصّ فاتورة هذا المتجر فعلاً
        $row = DB::table('bills')->where('id', $billId)->first();
        $this->assertNotNull($row, 'الرقم المُعاد لا يقابل فاتورة');
        $this->assertSame($store->id, (int) $row->store_id);
        $this->assertEqualsWithDelta(200, (float) $row->total_value, 0.001);
    }
}
