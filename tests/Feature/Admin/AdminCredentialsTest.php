<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\AdminAuthMiddleware;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * لوحة التحكم تعرض كلمة السر مرة واحدة بعد إنشاء حساب أو تعيين كلمة سر جديدة،
 * حتى حين يفشل إرسال الإيميل.
 */
class AdminCredentialsTest extends TestCase
{
    use RefreshDatabase;

    private function asAdmin(): static
    {
        return $this->withSession([AdminAuthMiddleware::SESSION_KEY => true]);
    }

    private function displayedPassword(TestResponse $response): ?string
    {
        preg_match('/id="cred-password"[^>]*>([^<]+)<\/code>/u', $response->getContent(), $m);

        return isset($m[1]) ? html_entity_decode(trim($m[1]), ENT_QUOTES) : null;
    }

    private function createStoreViaPanel(string $email = 'owner@test.local'): TestResponse
    {
        return $this->asAdmin()->followingRedirects()->post('/admin/stores', [
            'name' => 'متجر النور',
            'owner_name' => 'طارق',
            'email' => $email,
            'phone_number' => '0999111222',
            'days_active' => 30,
            'allowed_platforms' => 'both',
        ]);
    }

    public function test_created_account_password_is_shown_and_actually_logs_in(): void
    {
        Notification::fake();

        $response = $this->createStoreViaPanel();

        $response->assertOk()
            ->assertSee('تم إنشاء حساب')
            ->assertSee('owner@test.local')
            ->assertSee('أُرسلت البيانات أيضاً إلى بريد المالك');

        $password = $this->displayedPassword($response);
        $this->assertNotNull($password, 'كلمة السر غير معروضة');

        $store = Store::where('email', 'owner@test.local')->firstOrFail();
        $this->assertTrue(Hash::check($password, $store->password), 'المعروضة لا تطابق المحفوظة');
    }

    public function test_reset_password_shows_the_new_password_and_old_one_stops_working(): void
    {
        Notification::fake();

        $old = $this->displayedPassword($this->createStoreViaPanel());
        $store = Store::where('email', 'owner@test.local')->firstOrFail();

        $response = $this->asAdmin()->followingRedirects()
            ->post("/admin/stores/{$store->id}/reset-password");

        $response->assertOk()->assertSee('تم تعيين كلمة سر جديدة لحساب');

        $new = $this->displayedPassword($response);
        $this->assertNotNull($new);
        $this->assertNotSame($old, $new);

        $store->refresh();
        $this->assertTrue(Hash::check($new, $store->password));
        $this->assertFalse(Hash::check($old, $store->password));
    }

    public function test_password_is_shown_only_once(): void
    {
        Notification::fake();

        $password = $this->displayedPassword($this->createStoreViaPanel());
        $this->assertNotNull($password);

        $again = $this->asAdmin()->get('/admin');

        // 'cred-password' وحده موجود دائماً كاسم class في CSS الصفحة — نفحص معرّف الكرت
        $again->assertOk()
            ->assertDontSee($password)
            ->assertDontSee('id="credentials-card"', false);
    }

    public function test_page_is_not_cached_by_the_browser(): void
    {
        Notification::fake();

        $response = $this->createStoreViaPanel();

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_mail_failure_still_creates_the_account_and_shows_the_password(): void
    {
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('SMTP down'));

        $response = $this->createStoreViaPanel('nomail@test.local');

        // قبل الإصلاح: خطأ 500 بعد إنشاء الحساب، وكلمة سر لا يعرفها أحد
        $response->assertOk()->assertSee('تعذّر إرسال الإيميل');

        $password = $this->displayedPassword($response);
        $this->assertNotNull($password);

        $store = Store::where('email', 'nomail@test.local')->firstOrFail();
        $this->assertTrue(Hash::check($password, $store->password));
    }

    public function test_mail_failure_on_reset_still_shows_the_new_password(): void
    {
        Notification::fake();
        $this->createStoreViaPanel();
        $store = Store::where('email', 'owner@test.local')->firstOrFail();

        Notification::shouldReceive('send')->andThrow(new \RuntimeException('SMTP down'));

        $response = $this->asAdmin()->followingRedirects()
            ->post("/admin/stores/{$store->id}/reset-password");

        // قبل الإصلاح: تتغيّر كلمة السر ثم خطأ 500 — فيُقفل الحساب على صاحبه
        $response->assertOk()->assertSee('تعذّر إرسال الإيميل');

        $password = $this->displayedPassword($response);
        $this->assertTrue(Hash::check($password, $store->fresh()->password));
    }

    public function test_panel_requires_admin_session(): void
    {
        $this->post('/admin/stores', ['name' => 'x'])->assertRedirect('/admin/login');
        $this->assertSame(0, Store::count());
    }
}
