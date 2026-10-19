<?php

namespace App\Http\Controllers;

use App\Http\Requests\Store\CreateRequest;
use App\Http\Requests\Store\LoginRequest;
use App\Http\Requests\Store\UpdateProfileRequest;
use App\Http\Requests\Store\ReactiveAccount;
use App\Http\Requests\Store\ResetPassword;
use App\Models\Store;
use App\Services\StoreService;
use Illuminate\Http\Request;

class StoreController extends Controller
{
    private $storeService;

    public function __construct(StoreService $storeService) {
        $this->storeService = $storeService;
    }

    public function index()
    {
        return $this->storeService->getAll();
    }

    public function create(CreateRequest $request) {
        return $this->storeService->create($request->validated());
    }

    public function resetPassword(ResetPassword $request, Store $store)
    {
        return $this->storeService->resetPassword($request->validated(), $store);
    }

    public function reactive(ReactiveAccount $request, Store $store)
    {
        return $this->storeService->reactive($request->validated(), $store);
    }

    public function login(LoginRequest $request)
    {
        return $this->storeService->login($request->validated());
    }

    public function logout(Request $request)
    {
        return $this->storeService->logout($request);
    }

    public function profile()
    {
        return $this->storeService->getProfile();
    }

    public function updateProfile(UpdateProfileRequest $request)
    {
        return $this->storeService->updateProfile($request->validated());
    }
}
