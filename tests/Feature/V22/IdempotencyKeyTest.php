<?php

namespace Tests\Feature\V22;

use App\Models\IdempotencyKey;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\V13\V13TestCase;

/**
 * منع تكرار طلبات الإنشاء بالترويسة Idempotency-Key (فاتورة، دفعة، مرتجع).
 *
 * التطبيق يعيد إرسال الطلب نفسه تلقائياً عند انقطاع الاستجابة؛ الإعادة يجب أن تُعيد
 * الاستجابة الأصلية دون إنشاء سجل ثانٍ أو خصم المخزون مرتين.
 */
class IdempotencyKeyTest extends V13TestCase
{
    private function postWithKey(Store $store, string $uri, array $payload, ?string $key): TestResponse
    {
        $request = $this->asStore($store);
        if ($key !== null) {
            $request = $request->withHeader('Idempotency-Key', $key);
        }

        return $request->postJson($uri, $payload);
    }

    private function billPayload(string $type, ?int $contactId, int $productId, int $quantity): array
    {
        $payload = [
            'type' => $type,
            'paid' => 1,
            'created_at' => '2026-11-10 10:00:00',
            'items' => [['product_id' => $productId, 'quantity' => $quantity, 'price' => 100]],
        ];
        if ($contactId !== null) {
            $payload['contact_id'] = $contactId;
        }

        return $payload;
    }

    private function billCount(Store $store): int
    {
        return DB::table('bills')->where('store_id', $store->id)->count();
    }

    public function test_without_header_behaviour_is_unchanged(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);
        $payload = $this->billPayload('زبون عام', null, $product->id, 2);

        $first = $this->postWithKey($store, '/api/bill/store', $payload, null);
        $second = $this->postWithKey($store, '/api/bill/store', $payload, null);

        $first->assertStatus(201)->assertHeaderMissing('Idempotent-Replayed');
        $second->assertStatus(201)->assertHeaderMissing('Idempotent-Replayed');
        $this->assertSame(2, $this->billCount($store));
        $this->assertSame(6, $this->stock($product->id));
        $this->assertSame(0, DB::table('idempotency_keys')->count());
    }

    public function test_same_key_twice_creates_one_bill_and_replays_the_original_response(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);
        $payload = $this->billPayload('زبون عام', null, $product->id, 3);
        $key = (string) Str::uuid();

        $first = $this->postWithKey($store, '/api/bill/store', $payload, $key);
        $first->assertStatus(201)->assertJson(['success' => true])->assertHeaderMissing('Idempotent-Replayed');

        $second = $this->postWithKey($store, '/api/bill/store', $payload, $key);
        $second->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertSame(1, $this->billCount($store));
        $this->assertSame(7, $this->stock($product->id));

        $row = DB::table('idempotency_keys')->where('store_id', $store->id)->where('key', $key)->first();
        $this->assertSame(201, (int) $row->response_status);
        $this->assertSame($first->getContent(), $row->response_body);
    }

    public function test_replay_runs_before_validation_so_a_bill_that_emptied_the_stock_is_replayed(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 4]);
        $customer = $this->createContact($store, 'زبون');
        $payload = $this->billPayload('زبون خاص', $customer->id, $product->id, 4);
        $key = (string) Str::uuid();

        $first = $this->postWithKey($store, '/api/bill/store', $payload, $key);
        $first->assertStatus(201);
        $this->assertSame(0, $this->stock($product->id));

        // بدون المفتاح كانت الإعادة ستفشل بـ«الكمية غير كافية»
        $retry = $this->postWithKey($store, '/api/bill/store', $payload, $key);
        $retry->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($first->getContent(), $retry->getContent());
        $this->assertSame(1, $this->billCount($store));
        $this->assertSame(0, $this->stock($product->id));
    }

    public function test_failed_response_is_not_stored_and_the_same_request_can_succeed_later(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 1]);
        $customer = $this->createContact($store, 'زبون');
        $payload = $this->billPayload('زبون خاص', $customer->id, $product->id, 3);
        $key = (string) Str::uuid();

        $this->assertApiError($this->postWithKey($store, '/api/bill/store', $payload, $key), 422);
        $this->assertSame(0, DB::table('idempotency_keys')->count());
        $this->assertSame(0, $this->billCount($store));

        // تغيّر الوضع (وصل مخزون) ثم أعاد التطبيق المحاولة بالطلب والمفتاح نفسيهما
        DB::table('products')->where('id', $product->id)->update(['quantity' => 5]);

        $this->postWithKey($store, '/api/bill/store', $payload, $key)
            ->assertStatus(201)->assertHeaderMissing('Idempotent-Replayed');
        $this->postWithKey($store, '/api/bill/store', $payload, $key)
            ->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame(1, $this->billCount($store));
        $this->assertSame(2, $this->stock($product->id));
    }

    public function test_same_key_with_a_different_body_is_rejected(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);
        $key = (string) Str::uuid();

        $this->postWithKey($store, '/api/bill/store', $this->billPayload('زبون عام', null, $product->id, 1), $key)
            ->assertStatus(201);

        $response = $this->postWithKey($store, '/api/bill/store', $this->billPayload('زبون عام', null, $product->id, 2), $key);
        $this->assertApiError($response, 422, 'مفتاح الطلب مستخدم لطلب مختلف');
        $response->assertHeaderMissing('Idempotent-Replayed');

        $this->assertSame(1, $this->billCount($store));
        $this->assertSame(9, $this->stock($product->id));
    }

    public function test_body_field_order_does_not_change_the_request_hash(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);
        $key = (string) Str::uuid();
        $payload = $this->billPayload('زبون عام', null, $product->id, 1);

        $this->postWithKey($store, '/api/bill/store', $payload, $key)->assertStatus(201);
        $this->postWithKey($store, '/api/bill/store', array_reverse($payload, true), $key)
            ->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame(1, $this->billCount($store));
    }

    public function test_invalid_key_is_rejected_without_running_the_request(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 10]);

        $response = $this->postWithKey($store, '/api/bill/store', $this->billPayload('زبون عام', null, $product->id, 1), 'bad key!');
        $this->assertApiError($response, 422, 'مفتاح الطلب غير صالح');
        $this->assertSame(0, $this->billCount($store));
    }

    public function test_payment_is_replayed_once(): void
    {
        $store = $this->createStore();
        $customer = $this->createContact($store, 'زبون', ['debts_value' => -500]);
        $payload = [
            'contact_id' => $customer->id,
            'value' => 200,
            'created_at' => '2026-11-10 10:00:00',
            'direction' => 'قبض',
        ];
        $key = (string) Str::uuid();

        $first = $this->postWithKey($store, '/api/payment/store', $payload, $key)->assertStatus(201);
        $balanceAfterFirst = $this->balance($customer->id);

        $second = $this->postWithKey($store, '/api/payment/store', $payload, $key)
            ->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertSame(1, DB::table('payments')->where('store_id', $store->id)->count());
        $this->assertMoney($balanceAfterFirst, $this->balance($customer->id));
    }

    public function test_bill_return_is_replayed_once(): void
    {
        $store = $this->createStore();
        $product = $this->createProduct($store, ['quantity' => 5, 'cost_price' => 40]);
        $customer = $this->createContact($store, 'زبون', ['debts_value' => -500]);
        $payload = [
            'contact_id' => $customer->id,
            'created_at' => '2026-11-10 10:00:00',
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'price' => 100]],
        ];
        $key = (string) Str::uuid();

        $first = $this->postWithKey($store, '/api/bill-return/store', $payload, $key)->assertStatus(201);
        $second = $this->postWithKey($store, '/api/bill-return/store', $payload, $key)
            ->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertSame(1, DB::table('bill_returns')->where('store_id', $store->id)->count());
        $this->assertSame(7, $this->stock($product->id));
        $this->assertMoney(-300, $this->balance($customer->id));
    }

    public function test_keys_are_scoped_per_store(): void
    {
        $storeA = $this->createStore('أ');
        $storeB = $this->createStore('ب');
        $productA = $this->createProduct($storeA, ['quantity' => 10]);
        $productB = $this->createProduct($storeB, ['quantity' => 10]);
        $key = (string) Str::uuid();

        $this->postWithKey($storeA, '/api/bill/store', $this->billPayload('زبون عام', null, $productA->id, 1), $key)
            ->assertStatus(201)->assertHeaderMissing('Idempotent-Replayed');
        $this->postWithKey($storeB, '/api/bill/store', $this->billPayload('زبون عام', null, $productB->id, 1), $key)
            ->assertStatus(201)->assertHeaderMissing('Idempotent-Replayed');

        $this->assertSame(1, $this->billCount($storeA));
        $this->assertSame(1, $this->billCount($storeB));
        $this->assertSame(9, $this->stock($productA->id));
        $this->assertSame(9, $this->stock($productB->id));
    }

    public function test_keys_older_than_thirty_days_are_pruned(): void
    {
        $store = $this->createStore();
        DB::table('idempotency_keys')->insert([
            ['store_id' => $store->id, 'key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64),
                'response_status' => 201, 'response_body' => '{}', 'created_at' => now()->subDays(31)],
            ['store_id' => $store->id, 'key' => (string) Str::uuid(), 'request_hash' => str_repeat('b', 64),
                'response_status' => 201, 'response_body' => '{}', 'created_at' => now()->subDays(5)],
        ]);

        $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]])->assertSuccessful();

        $this->assertSame(1, DB::table('idempotency_keys')->count());
        $this->assertSame(str_repeat('b', 64), DB::table('idempotency_keys')->value('request_hash'));
    }
}
