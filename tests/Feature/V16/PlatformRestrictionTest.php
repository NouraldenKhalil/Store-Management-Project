<?php

namespace Tests\Feature\V16;

use App\Http\Middleware\AdminAuthMiddleware;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Tests\Feature\V13\V13TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * تقييد الحساب بمنصّة الدخول (§8 من مواصفات 1.6).
 *
 * الحالات مأخوذة من المواصفات حرفياً، وكل عملية تمرّ عبر الـ API.
 */
class PlatformRestrictionTest extends V13TestCase
{
    /* ------------------------------ أدوات ------------------------------ */

    private function login(Store $store, ?string $platform): \Illuminate\Testing\TestResponse
    {
        $payload = ['email' => $store->email, 'password' => 'password'];

        if ($platform !== null) {
            $payload['platform'] = $platform;
        }

        return $this->postJson('/api/account/login', $payload);
    }

    /** توكن كما كانت تصدره النسخ قبل 1.6: بلا claim المنصّة. */
    private function legacyToken(Store $store): string
    {
        return JWTAuth::claims(['token_version' => $store->token_version])->fromUser($store);
    }

    private function getWithToken(string $token): \Illuminate\Testing\TestResponse
    {
        $this->resetTenantState();

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ])->getJson('/api/product');
    }

    /* ------------------------------ تسجيل الدخول ------------------------------ */

    public function test_an_unrestricted_account_logs_in_from_both_platforms(): void
    {
        $store = $this->createStore('متجر مفتوح', 'both');

        $this->login($store, 'desktop')->assertOk();
        $this->login($store, 'mobile')->assertOk();
    }

    public function test_a_desktop_only_account_logs_in_from_desktop(): void
    {
        $store = $this->createStore('متجر حاسوب', 'desktop');

        $this->login($store, 'desktop')->assertOk();
    }

    public function test_a_desktop_only_account_is_refused_on_mobile(): void
    {
        $store = $this->createStore('متجر حاسوب', 'desktop');

        $this->login($store, 'mobile')
            ->assertStatus(403)
            ->assertJsonPath('error_message', 'هذا الحساب مسموح له بالدخول من الكمبيوتر فقط');
    }

    public function test_a_mobile_only_account_is_refused_on_desktop(): void
    {
        $store = $this->createStore('متجر جوال', 'mobile');

        $this->login($store, 'desktop')
            ->assertStatus(403)
            ->assertJsonPath('error_message', 'هذا الحساب مسموح له بالدخول من الجوال فقط');
    }

    public function test_logging_in_without_a_platform_is_refused_as_an_outdated_app(): void
    {
        $store = $this->createStore('متجر', 'both');

        $this->login($store, null)
            ->assertStatus(422)
            ->assertJsonPath('error_message', 'يجب تحديث التطبيق للمتابعة');
    }

    /**
     * ترتيب الفحص (§3): كلمة المرور أولاً، فلا تُكشف صلاحية منصّة حساب
     * لمن لا يملك كلمة مروره.
     */
    public function test_a_wrong_password_returns_401_even_when_the_platform_is_also_forbidden(): void
    {
        $store = $this->createStore('متجر حاسوب', 'desktop');

        $this->postJson('/api/account/login', [
            'email' => $store->email,
            'password' => 'wrong-password',
            'platform' => 'mobile',
        ])->assertStatus(401);
    }

    /* ------------------------------ الفرض على كل طلب ------------------------------ */

    /**
     * التوكن محفوظ دائماً على الجهاز ولا شيء يعيد إصداره، فرفض التوكنات
     * القديمة يعني إجبار كل مستخدم قائم على حذف متجره. تمرّ ما دام الحساب
     * غير مقيّد — القيد بلا معنى حين تكون المنصّتان مسموحتين.
     */
    public function test_an_old_token_still_works_for_an_unrestricted_account(): void
    {
        $store = $this->createStore('متجر', 'both');

        $this->getWithToken($this->legacyToken($store))->assertOk();
    }

    public function test_an_old_token_is_rejected_for_a_restricted_account(): void
    {
        $store = $this->createStore('متجر حاسوب', 'desktop');

        $this->getWithToken($this->legacyToken($store))
            ->assertStatus(401)
            ->assertJsonPath('error_message', 'انتهت الجلسة، سجّل الدخول من جديد')
            ->assertJsonPath('data.reauth_required', true);
    }

    /**
     * تقييد حساب كان مفتوحاً يُبطل التوكن القديم فوراً، فلا ينجو أحد من
     * القيد لمجرّد أن توكنه أقدم من الميزة.
     */
    public function test_restricting_an_account_invalidates_its_old_token(): void
    {
        $store = $this->createStore('متجر', 'both');
        $token = $this->legacyToken($store);

        $this->getWithToken($token)->assertOk();

        DB::table('stores')->where('id', $store->id)
            ->update(['allowed_platforms' => 'mobile']);

        $this->getWithToken($token)->assertStatus(401);
    }

    public function test_a_valid_token_stops_working_once_the_admin_forbids_its_platform(): void
    {
        $store = $this->createStore('متجر', 'both');
        $token = $this->tokenFor($store, 'mobile');

        // مسموح الآن
        $this->getWithToken($token)->assertOk();

        // المدير يقيّده بالحاسوب — بلا رفع token_version وبلا إعادة دخول
        DB::table('stores')->where('id', $store->id)
            ->update(['allowed_platforms' => 'desktop']);

        $this->getWithToken($token)
            ->assertStatus(403)
            ->assertJsonPath('error_message', 'هذا الحساب مسموح له بالدخول من الكمبيوتر فقط');
    }

    public function test_the_allowed_platform_keeps_working_after_the_change(): void
    {
        $store = $this->createStore('متجر', 'both');
        $desktopToken = $this->tokenFor($store, 'desktop');

        DB::table('stores')->where('id', $store->id)
            ->update(['allowed_platforms' => 'desktop']);

        $this->getWithToken($desktopToken)->assertOk();
    }

    /* ------------------------------ علامة إنهاء الجلسة ------------------------------ */

    public function test_a_platform_denial_is_flagged_as_ending_the_session(): void
    {
        $store = $this->createStore('متجر', 'both');
        $token = $this->tokenFor($store, 'mobile');

        DB::table('stores')->where('id', $store->id)
            ->update(['allowed_platforms' => 'desktop']);

        $this->getWithToken($token)
            ->assertStatus(403)
            ->assertJsonPath('data.session_ended', true);
    }

    public function test_an_expired_subscription_is_flagged_as_ending_the_session(): void
    {
        $store = $this->createStore('متجر', 'both');

        DB::table('stores')->where('id', $store->id)
            ->update(['expire_date' => now()->subDay()]);

        $this->getWithToken($this->tokenFor($store))
            ->assertStatus(403)
            ->assertJsonPath('data.session_ended', true);
    }

    /**
     * الحارس الحقيقي: 403 عاديّة (حذف صنف مرتبط بمنتجات) يجب ألا تحمل
     * العلامة، وإلا أخرج التطبيقُ المستخدمَ عند كل خطأ عمل من هذا النوع.
     */
    public function test_an_ordinary_403_is_not_flagged_as_ending_the_session(): void
    {
        $store = $this->createStore('متجر', 'both');
        $product = $this->createProduct($store);

        $response = $this->asStore($store)
            ->deleteJson('/api/category/' . $product->category_id);

        $response->assertStatus(403);
        $this->assertArrayNotHasKey('data', $response->json());
    }

    /* ------------------------------ لوحة الإدارة ------------------------------ */

    public function test_the_admin_changes_the_platform_without_logging_anyone_out(): void
    {
        $store = $this->createStore('متجر', 'both');
        $versionBefore = $store->token_version;

        $this->withSession([AdminAuthMiddleware::SESSION_KEY => true])
            ->post(route('admin.stores.updatePlatform', $store), [
                'allowed_platforms' => 'mobile',
            ])
            ->assertRedirect(route('admin.stores.index'));

        $row = DB::table('stores')->where('id', $store->id)->first();

        $this->assertSame('mobile', $row->allowed_platforms);
        $this->assertSame($versionBefore, $row->token_version);
    }

    public function test_the_admin_cannot_set_an_unknown_platform(): void
    {
        $store = $this->createStore('متجر', 'both');

        $this->withSession([AdminAuthMiddleware::SESSION_KEY => true])
            ->post(route('admin.stores.updatePlatform', $store), [
                'allowed_platforms' => 'web',
            ])
            ->assertSessionHasErrors('allowed_platforms');

        $this->assertSame(
            'both',
            DB::table('stores')->where('id', $store->id)->value('allowed_platforms')
        );
    }
}
