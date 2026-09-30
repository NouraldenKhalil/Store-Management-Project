<?php

namespace App\Services;

use App\Models\Store;
use App\Notifications\SendAccountInfoNotification;
use App\Repositories\StoreRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * منطق إدارة الحسابات المشترك بين واجهة الـ API ولوحة التحكم.
 *
 * ترجع هذه الطبقة قيماً عادية (لا JsonResponse) حتى يستطيع كل مستدعٍ
 * تغليفها بالشكل الذي يناسبه: الـ API يغلّفها بـ JSON، ولوحة التحكم
 * تحوّلها إلى redirect. هكذا يبقى منطق توليد كلمة السر وإرسال الإيميل
 * وحساب تاريخ الانتهاء في مكان واحد فقط.
 */
class AdminStoreService
{
    private StoreRepository $storeRepository;

    public function __construct(StoreRepository $storeRepository)
    {
        $this->storeRepository = $storeRepository;
    }

    /**
     * إنشاء حساب متجر جديد بكلمة سر مولّدة، وإرسالها إلى بريد المالك.
     *
     * فشل الإيميل لا يُفشل العملية (انظر sendCredentials)، وكلمة السر
     * تُرجَع ليعرضها المدير — فهي المرجع حتى لو لم يصل الإيميل.
     *
     * @return array{store: Store, password: string, mail_sent: bool}
     */
    public function createStore(array $inputs): array
    {
        $inputs['days_active'] = (int) $inputs['days_active'];
        $password = $this->generatePassword();
        $inputs['password'] = $password;

        $store = $this->storeRepository->create($inputs);

        $mailSent = $this->sendCredentials($store, $inputs['email'], $password);

        return ['store' => $store, 'password' => $password, 'mail_sent' => $mailSent];
    }

    /**
     * تعيين كلمة سر جديدة وإرسالها إلى بريد المتجر.
     * إن لم تُمرَّر كلمة سر تُولَّد واحدة عشوائية.
     *
     * @return array{password: string, mail_sent: bool} كلمة السر الجديدة كنص
     *         صريح (لعرضها مرة واحدة) وهل وصل الإيميل
     */
    public function resetPassword(Store $store, ?string $password = null): array
    {
        $password = $password ?: $this->generatePassword();

        $this->storeRepository->update(
            ['password' => Hash::make($password)],
            $store
        );

        $mailSent = $this->sendCredentials($store, $store->email, $password);

        return ['password' => $password, 'mail_sent' => $mailSent];
    }

    /**
     * تمديد الاشتراك.
     *
     * إن كان الاشتراك منتهياً تبدأ المدة من اليوم، وإلا تُضاف فوق
     * تاريخ الانتهاء الحالي حتى لا يخسر المتجر الأيام المتبقية له.
     */
    public function extendSubscription(Store $store, int $days): Carbon
    {
        $expire_date = now() > $store->expire_date
            ? now()->addDays($days)
            : $store->expire_date->copy()->addDays($days);

        $this->storeRepository->update(['expire_date' => $expire_date], $store);

        return $expire_date;
    }

    /**
     * تعديل منصّات الدخول المسموحة (§5.3 من مواصفات 1.6).
     *
     * لا يرفع `token_version` عمداً: `VerifyJwtToken` يفحص المنصّة مع كل
     * طلب مقابل هذه القيمة، فالجهاز الممنوع ينقطع من أول طلب بينما يبقى
     * الجهاز المسموح داخلاً بلا إعادة تسجيل دخول.
     */
    public function updatePlatform(Store $store, string $allowedPlatforms): void
    {
        $this->storeRepository->update(
            ['allowed_platforms' => $allowedPlatforms],
            $store
        );
    }

    /**
     * إيقاف الحساب فوراً.
     *
     * يعتمد على آليتين قائمتين بدل اختراع حالة جديدة:
     *   - expire_date = now()  ⇒ CheckActivationMiddleware يمنع كل الطلبات
     *   - token_version++      ⇒ تبطل كل توكنات JWT الحالية فيُطرد من كل الأجهزة
     */
    public function suspend(Store $store): void
    {
        $this->storeRepository->update([
            'expire_date' => now(),
            'token_version' => $store->token_version + 1,
        ], $store);
    }

    /**
     * يرسل بيانات الدخول بالإيميل ويعيد نجاح الإرسال.
     *
     * الإشعار يُرسل مباشرة (ليس في طابور)، فأي عطل في خادم البريد كان يرمي
     * استثناءً **بعد** حفظ الحساب أو تغيير كلمة السر — فيحصل المدير على خطأ
     * 500 وكلمة سر لا يعرفها أحد (ومع «كلمة سر جديدة» يُقفل الحساب على صاحبه).
     * الآن يُسجَّل العطل ويكمل الطلب، وكلمة السر تُعرض للمدير.
     */
    private function sendCredentials(Store $store, string $email, string $password): bool
    {
        try {
            $store->notify(new SendAccountInfoNotification([
                'email' => $email,
                'password' => $password,
            ]));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    private function generatePassword(): string
    {
        return Str::password(8, letters: true, numbers: true, symbols: false);
    }
}
