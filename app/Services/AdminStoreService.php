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
     * @return array{store: Store, password: string}
     */
    public function createStore(array $inputs): array
    {
        $inputs['days_active'] = (int) $inputs['days_active'];
        $password = $this->generatePassword();
        $inputs['password'] = $password;

        $store = $this->storeRepository->create($inputs);

        $store->notify(new SendAccountInfoNotification([
            'email' => $inputs['email'],
            'password' => $password,
        ]));

        return ['store' => $store, 'password' => $password];
    }

    /**
     * تعيين كلمة سر جديدة وإرسالها إلى بريد المتجر.
     * إن لم تُمرَّر كلمة سر تُولَّد واحدة عشوائية.
     *
     * @return string كلمة السر الجديدة كنص صريح (لعرضها مرة واحدة عند الحاجة)
     */
    public function resetPassword(Store $store, ?string $password = null): string
    {
        $password = $password ?: $this->generatePassword();

        $this->storeRepository->update(
            ['password' => Hash::make($password)],
            $store
        );

        $store->notify(new SendAccountInfoNotification([
            'email' => $store->email,
            'password' => $password,
        ]));

        return $password;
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

    private function generatePassword(): string
    {
        return Str::password(8, letters: true, numbers: true, symbols: false);
    }
}
