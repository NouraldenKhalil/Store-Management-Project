<?php

namespace Tests\Feature\V13;

use App\Models\Category;
use App\Models\Contact;
use App\Models\Product;
use App\Models\Store;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * أساس اختبارات 1.3.0: متاجر حقيقية بتوكنات JWT حقيقية على قاعدة MySQL منفصلة.
 *
 * البيانات الأولية (منتجات، جهات اتصال...) تُنشأ مباشرة بالموديلات، والعملية المختبَرة
 * نفسها تمرّ دائماً عبر الـ API. القراءة للتحقق تتم بـ DB::table (بلا scopes).
 */
abstract class V13TestCase extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> مفتاحه "{معرّف المتجر}|{المنصّة}" */
    private array $tokens = [];

    private int $seq = 0;

    /* ------------------------------ المتاجر والمصادقة ------------------------------ */

    protected function createStore(string $name = 'متجر', string $allowedPlatforms = 'both'): Store
    {
        $this->seq++;

        return Store::create([
            'name' => $name . ' ' . $this->seq,
            'email' => "store{$this->seq}_" . uniqid() . '@test.local',
            'password' => Hash::make('password'),
            'owner_name' => 'مالك ' . $this->seq,
            'phone_number' => '0930000' . str_pad((string) $this->seq, 3, '0', STR_PAD_LEFT),
            'expire_date' => now()->addYear(),
            'token_version' => 1,
            'allowed_platforms' => $allowedPlatforms,
        ]);
    }

    /**
     * توكن حقيقي لهذا المتجر.
     *
     * يحمل claim المنصّة تماماً كما يصدره `StoreService::login` منذ 1.6،
     * وإلا رفضه `VerifyJwtToken` كتوكن من نسخة قديمة.
     */
    protected function tokenFor(Store $store, string $platform = 'desktop'): string
    {
        return $this->tokens[$store->id . '|' . $platform] ??= JWTAuth::claims([
            'token_version' => $store->token_version,
            'platform' => $platform,
        ])->fromUser($store);
    }

    /**
     * الطلبات التالية تُرسل بتوكن هذا المتجر (يستبدل أي متجر سابق).
     */
    protected function asStore(Store $store, string $platform = 'desktop'): static
    {
        $token = $this->tokenFor($store, $platform);
        $this->resetTenantState();

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ]);
    }

    /* ------------------------------ البيانات الأولية ------------------------------ */

    protected function createProduct(Store $store, array $attributes = []): Product
    {
        $this->seq++;
        $category = Category::create(['name' => 'تصنيف ' . $this->seq, 'store_id' => $store->id]);
        $unit = Unit::create(['name' => 'قطعة ' . $this->seq, 'symbol' => 'ق' . $this->seq, 'store_id' => $store->id]);

        return Product::create(array_merge([
            'name' => 'منتج ' . $this->seq,
            'quantity' => 10,
            'price' => 100,
            'cost_price' => 0,
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'store_id' => $store->id,
        ], $attributes));
    }

    protected function createContact(Store $store, string $type = 'زبون', array $attributes = []): Contact
    {
        $this->seq++;

        return Contact::create(array_merge([
            'name' => 'جهة ' . $this->seq,
            'phone_number' => '0990000' . str_pad((string) $this->seq, 3, '0', STR_PAD_LEFT),
            'address' => 'دمشق',
            'type' => $type,
            'debts_value' => 0,
            'store_id' => $store->id,
        ], $attributes));
    }

    /**
     * إنشاء فاتورة عبر الـ API (كما يفعل التطبيق) وإرجاع معرّفها.
     *
     * @param array<int, array{product_id:int, quantity:int, price:float|int, discount?:float|int}> $items
     */
    protected function createBillViaApi(
        Store $store,
        string $type,
        ?int $contactId,
        array $items,
        int $paid = 0,
        string $createdAt = '2026-09-10 10:00:00',
        ?string $note = null
    ): int {
        $payload = [
            'type' => $type,
            'paid' => $paid,
            'created_at' => $createdAt,
            'items' => $items,
        ];
        if ($contactId !== null) {
            $payload['contact_id'] = $contactId;
        }
        if ($note !== null) {
            $payload['note'] = $note;
        }

        $this->asStore($store)->postJson('/api/bill/store', $payload)->assertStatus(201);

        return (int) DB::table('bills')->where('store_id', $store->id)->max('id');
    }

    protected function createReturnViaApi(Store $store, int $contactId, array $items, string $createdAt = '2026-09-12 10:00:00', ?string $note = null): int
    {
        $this->asStore($store)->postJson('/api/bill-return/store', [
            'contact_id' => $contactId,
            'created_at' => $createdAt,
            'note' => $note,
            'items' => $items,
        ])->assertStatus(201);

        return (int) DB::table('bill_returns')->where('store_id', $store->id)->max('id');
    }

    /* ------------------------------ القراءة للتحقق ------------------------------ */

    protected function stock(int $productId): int
    {
        return (int) DB::table('products')->where('id', $productId)->value('quantity');
    }

    protected function costPrice(int $productId): float
    {
        return (float) DB::table('products')->where('id', $productId)->value('cost_price');
    }

    protected function balance(int $contactId): float
    {
        return (float) DB::table('contacts')->where('id', $contactId)->value('debts_value');
    }

    protected function bill(int $billId): ?object
    {
        return DB::table('bills')->where('id', $billId)->first();
    }

    /**
     * @return array<int, object>
     */
    protected function billItems(int $billId): array
    {
        return DB::table('bill_items')->where('bill_id', $billId)->orderBy('id')->get()->all();
    }

    /* ------------------------------ تأكيدات ------------------------------ */

    protected function assertMoney(float $expected, mixed $actual, string $message = ''): void
    {
        $this->assertIsNumeric($actual, $message);
        $this->assertEqualsWithDelta($expected, (float) $actual, 0.0001, $message);
    }

    protected function assertApiError(TestResponse $response, int $status, ?string $message = null): void
    {
        $response->assertStatus($status)->assertJson(['success' => false, 'status_code' => $status]);
        if ($message !== null) {
            $response->assertJson(['error_message' => $message]);
        }
    }
}
