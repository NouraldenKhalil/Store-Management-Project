<?php

namespace Tests\Feature\V14;

use Illuminate\Support\Facades\DB;

/**
 * §1.1 + §1.2 — باركود المنتج: فريد داخل المتجر الواحد، ومكرَّر مسموح بين متجرين،
 * والنص الفارغ يُحفظ NULL فلا يصطدم منتجان بلا باركود بقيد الفرادة.
 */
class ProductBarcodeTest extends V14TestCase
{
    private const DUPLICATE_MESSAGE = 'هذا الباركود مسجَّل لمنتج آخر';

    /** الحالة 1 من §5 */
    public function test_barcode_is_unique_inside_the_store_and_may_repeat_across_stores(): void
    {
        $storeA = $this->createStore();
        $storeB = $this->createStore();

        $first = $this->createProductViaApi($storeA, ['barcode' => '6221031492013']);
        $this->assertSame('6221031492013', $this->barcode($first));

        // نفس المتجر: الرمز نفسه مرفوض برسالة العقد
        $this->assertApiError(
            $this->postProduct($storeA, ['barcode' => '6221031492013']),
            422,
            self::DUPLICATE_MESSAGE
        );
        $this->assertSame(1, DB::table('products')->where('store_id', $storeA->id)->count());

        // متجر آخر: الرمز نفسه مقبول (الفرادة مركّبة مع store_id)
        $other = $this->createProductViaApi($storeB, ['barcode' => '6221031492013']);
        $this->assertSame('6221031492013', $this->barcode($other));

        // التعديل: أخذ رمز منتج آخر مرفوض
        $second = $this->createProductViaApi($storeA, ['barcode' => '6221031492020']);
        $this->assertApiError(
            $this->asStore($storeA)->postJson("/api/product/{$second}", ['barcode' => '6221031492013']),
            422,
            self::DUPLICATE_MESSAGE
        );
        $this->assertSame('6221031492020', $this->barcode($second));

        // التعديل: إعادة إرسال رمز المنتج نفسه مقبول (ignore على السجل الحالي)
        $this->asStore($storeA)->postJson("/api/product/{$second}", ['barcode' => '6221031492020'])
            ->assertStatus(201);
        $this->assertSame('6221031492020', $this->barcode($second));

        // ورمز متجر آخر لا يمنع استعماله هنا
        $this->asStore($storeB)->postJson("/api/product/{$other}", ['barcode' => '6221031492020'])
            ->assertStatus(201);
        $this->assertSame('6221031492020', $this->barcode($other));
    }

    /** الحالة 2 من §5 */
    public function test_empty_barcode_is_stored_as_null_and_never_collides(): void
    {
        $store = $this->createStore();

        $blank = $this->createProductViaApi($store, ['barcode' => '']);
        $this->assertNull($this->barcode($blank));

        // منتج ثانٍ بلا باركود: NULL لا يُعتبر مكرَّراً في فهرس الفرادة
        $alsoBlank = $this->createProductViaApi($store, ['barcode' => '']);
        $this->assertNull($this->barcode($alsoBlank));

        // فراغات فقط = فارغ · وغياب الحقل تماماً (التطبيق القديم) = فارغ
        $spaces = $this->createProductViaApi($store, ['barcode' => '   ']);
        $this->assertNull($this->barcode($spaces));
        $missing = $this->createProductViaApi($store);
        $this->assertNull($this->barcode($missing));

        $this->assertSame(4, DB::table('products')->where('store_id', $store->id)->whereNull('barcode')->count());

        // الفراغات المحيطة تُقصّ ولا تُحفظ
        $trimmed = $this->createProductViaApi($store, ['barcode' => '  777888  ']);
        $this->assertSame('777888', $this->barcode($trimmed));

        // التعديل بنص فارغ يمسح الرمز، وغياب الحقل لا يغيّره
        $this->asStore($store)->postJson("/api/product/{$trimmed}", ['price' => 111])->assertStatus(201);
        $this->assertSame('777888', $this->barcode($trimmed));

        $this->asStore($store)->postJson("/api/product/{$trimmed}", ['barcode' => ''])->assertStatus(201);
        $this->assertNull($this->barcode($trimmed));

        // ومنتج آخر يمسح رمزه أيضاً بلا اصطدام
        $this->asStore($store)->postJson("/api/product/{$blank}", ['barcode' => ''])->assertStatus(201);
        $this->assertNull($this->barcode($blank));
    }

    public function test_barcode_is_returned_by_the_api_and_rejected_when_too_long(): void
    {
        $store = $this->createStore();
        $id = $this->createProductViaApi($store, ['barcode' => '9501101530003']);

        $this->assertSame(
            '9501101530003',
            $this->asStore($store)->getJson("/api/product/{$id}")->assertOk()->json('data.product.barcode')
        );

        $this->assertApiError($this->postProduct($store, ['barcode' => str_repeat('9', 65)]), 422);
        $this->assertSame(1, DB::table('products')->where('store_id', $store->id)->count());
    }
}
