<?php

namespace App\Services;

use App\Http\Resources\StoreResource;
use App\Models\Store;
use App\Notifications\SendAccountInfoNotification;
use App\Repositories\StoreRepository;
use App\Traits\ApiResponseTrait;
use App\Traits\ImageTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tymon\JWTAuth\Facades\JWTAuth;

class StoreService
{
    use ApiResponseTrait;
    use ImageTrait;

    private StoreRepository $storeRepository;
    private AdminStoreService $adminStoreService;

    public function __construct(
        StoreRepository $storeRepository,
        AdminStoreService $adminStoreService
    ) {
        $this->storeRepository = $storeRepository;
        $this->adminStoreService = $adminStoreService;
    }

    public function getAll()
    {
        $stores = Store::all();
        return $this->sendResponse([
            'stores' => StoreResource::collection($stores)
        ], 'تم الحصول على جميع الحسابات المسجلة في النظام');
    }

    public function create(array $inputs)
    {
        $this->adminStoreService->createStore($inputs);
        return $this->sendResponse([], 'تم إنشاء الحساب بنجاح', 201);
    }

    public function resetPassword(array $inputs, Store $store)
    {
        $this->adminStoreService->resetPassword($store, $inputs['password'] ?? null);
        return $this->sendResponse([], 'تم تغيير كلمة السر بنجاح');
    }

    public function reactive(array $inputs, Store $store)
    {
        $this->adminStoreService->extendSubscription($store, (int) $inputs['days_active']);
        return $this->sendResponse([], 'تم تجديد فترة صلاحية الحساب');
    }

    public function login(array $inputs)
    {
        $credentials = [
            'email' => $inputs['email'],
            'password' => $inputs['password'],
        ];

        if (!$token = JWTAuth::attempt($credentials)) {
            return $this->sendError('كلمة المرور غير صحيحة', 401);
        }

        $store = auth()->user();

        $platform = $inputs['platform'] ?? null;

        // بعد كلمة المرور عمداً: لا نكشف قيد منصّة حساب لمن لا يملك كلمة
        // مروره. ولا يُفحص القيد إلا إذا أعلن العميل منصّته — إلزامُها كان
        // يقفل حسابات عاملة على النسخ الأقدم.
        if ($platform !== null && ! $store->allowsPlatform($platform)) {
            return $this->sendError($store->platformDenialMessage(), 403);
        }

        $claims = ['token_version' => $store->token_version];
        if ($platform !== null) {
            $claims['platform'] = $platform;
        }

        $token = JWTAuth::claims($claims)->fromUser($store);

        return $this->sendResponse(['token' => $token,], 'تم تسجيل الدخول بنجاح.');
    }

    public function logout(Request $request)
    {
        if($request['all_devices']){
            $store = auth()->user();
            $store->increment('token_version');
            return $this->sendResponse([], 'تم تسجيل الخروج من جميع الأجهزة بنجاح.');
        }
        $token = $request->header('Authorization');
        JWTAuth::invalidate($token);
        return $this->sendResponse([], 'تم تسجيل الخروج بنجاج.');
    }

    /**
     * هوية المحل المطبوعة (§1.3 من مواصفات 2.0).
     *
     * `name` مُضمَّن في الرد ليعرف التطبيق البديل حين يكون الاسم التجاري
     * فارغاً — فلا تُطبع فاتورة بلا اسم.
     */
    public function getProfile()
    {
        $store = JWTAuth::user();

        return $this->sendResponse(
            $this->profilePayload($store),
            'تم الحصول على معلومات المحل'
        );
    }

    public function updateProfile(array $inputs)
    {
        $store = JWTAuth::user();

        $attributes = [];
        foreach (['business_name', 'business_phone', 'business_address'] as $key) {
            // array_key_exists لا isset: إرسال الحقل فارغاً يعني «امسحه».
            if (array_key_exists($key, $inputs)) {
                $value = is_string($inputs[$key]) ? trim($inputs[$key]) : $inputs[$key];
                $attributes[$key] = ($value === '' || $value === null) ? null : $value;
            }
        }

        if (isset($inputs['logo'])) {
            $attributes['logo'] = $this->updateImage('store', $store, $inputs['logo'], 'logo');
        }

        // سعر الصرف: غيابه لا يمسّه، وإرساله فارغاً يمسحه.
        if (array_key_exists('exchange_rate', $inputs)) {
            $rate = $inputs['exchange_rate'];
            $attributes['exchange_rate'] = ($rate === '' || $rate === null) ? null : (float) $rate;
        }

        if ($attributes !== []) {
            $store->update($attributes);
        }

        return $this->sendResponse(
            $this->profilePayload($store->fresh()),
            'تم حفظ معلومات المحل'
        );
    }

    /** @return array<string, string|null> */
    private function profilePayload($store): array
    {
        return [
            'name' => $store->name,
            'business_name' => $store->business_name,
            'business_phone' => $store->business_phone,
            'business_address' => $store->business_address,
            // رابط كامل لا مسار تخزين — التطبيق يعرضه كما هو، تماماً
            // كصور المنتجات.
            'logo' => $store->logo === null
                ? null
                : $this->getImageUrlFromPath($store->logo),
            // ليرة سورية لكل دولار — للطباعة فقط، لا يدخل في أي حساب.
            'exchange_rate' => $store->exchange_rate === null
                ? null
                : (float) $store->exchange_rate,
        ];
    }
}
