<?php

namespace App\Services;

use App\Http\Resources\StoreResource;
use App\Models\Store;
use App\Notifications\SendAccountInfoNotification;
use App\Repositories\StoreRepository;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tymon\JWTAuth\Facades\JWTAuth;

class StoreService
{
    use ApiResponseTrait;

    private StoreRepository $storeRepository;

    public function __construct(StoreRepository $storeRepository)
    {
        $this->storeRepository = $storeRepository;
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
        $inputs['days_active'] = (int)$inputs['days_active'];
        $password = Str::password(8, letters: true, numbers: true, symbols: false);
        $inputs['password'] = $password;
        $store = $this->storeRepository->create($inputs);
        $store->notify(new SendAccountInfoNotification([
            'email' => $inputs['email'],
            'password' => $password,
        ]));
        return $this->sendResponse([], 'تم إنشاء الحساب بنجاح', 201);
    }

    public function resetPassword(array $inputs, Store $store)
    {
        if (isset($inputs['password'])) {
            $password = $inputs['password'];
        } else {
            $password = Str::password(8, letters: true, numbers: true, symbols: false);
        }
        $inputs['password'] = Hash::make($password);
        $this->storeRepository->update($inputs, $store);
        $store->notify(new SendAccountInfoNotification([
            'email' => $store->email,
            'password' => $password,
        ]));
        return $this->sendResponse([], 'تم تغيير كلمة السر بنجاح');
    }

    public function reactive(array $inputs, Store $store)
    {
        $inputs['days_active'] = (int)$inputs['days_active'];
        if (now() > $store->expire_date) {
            $expire_date = now()->addDays($inputs['days_active']);
        } else {
            $expire_date = $store->expire_date->addDays($inputs['days_active']);
        }
        $this->storeRepository->update([
            'expire_date' => $expire_date,
        ], $store);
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

        $token = JWTAuth::claims([
            'token_version' => $store->token_version
        ])->fromUser($store);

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
}
