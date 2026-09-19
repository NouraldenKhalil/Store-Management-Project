<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * حماية: RefreshDatabase يمسح القاعدة بالكامل، فلا يُسمح بتشغيل الاختبارات
     * إلا على قاعدة اختبار منفصلة (اسمها ينتهي بـ _test — راجع phpunit.xml).
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' && !str_ends_with(strtolower($database), '_test')) {
            throw new RuntimeException(
                "Refusing to run tests against database '{$database}'. Use the separate *_test database (phpunit.xml)."
            );
        }

        return $app;
    }

    /**
     * كل طلب HTTP في الاختبار يُعامَل كعملية PHP مستقلة (كما في PHP-FPM على الخادم).
     *
     * مكتبة tymon/jwt-auth تحفظ التوكن المحلَّل (singleton 'tymon.jwt' و 'tymon.jwt.auth')
     * والحارس يحفظ المستخدم، فيبقيان من الطلب السابق داخل نفس العملية. الـ global scope
     * (BelongsToStore) يقرأ المتجر عبرهما، فبدون هذا التصفير يُقيَّد طلب المتجر B بالمتجر A.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->resetTenantState();

        try {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        } finally {
            $this->resetTenantState();
        }
    }

    /**
     * يمسح المتجر المحفوظ من آخر طلب: بعدها لا يوجد مستخدم (Tenant::id() = null)
     * فتكون استعلامات Eloquent داخل كود الاختبار نفسه غير مقيّدة بمتجر.
     */
    protected function resetTenantState(): void
    {
        if (!isset($this->app)) {
            return;
        }

        // التوكن المحفوظ: JWTGuard يستعمل 'tymon.jwt'، والواجهة JWTAuth تستعمل 'tymon.jwt.auth'
        $this->app['tymon.jwt']->unsetToken();
        $this->app['tymon.jwt.auth']->unsetToken();

        // المستخدم المحفوظ: JWTAuth::user() يسأل الحارس الذي حُقن في مزوّد tymon عند إنشائه
        // (singleton) — وليس بالضرورة الحارس الحالي في AuthManager — لذلك يُمسح الاثنان.
        $providerGuard = (fn () => $this->auth)->call($this->app['tymon.jwt.provider.auth']);
        $providerGuard->forgetUser();
        $this->app['auth']->guard('api')->forgetUser();

        // الطلب الحالي هو من يُحلَّل منه التوكن عند أول سؤال عن المستخدم
        $this->app->instance('request', Request::create('/'));
    }
}
