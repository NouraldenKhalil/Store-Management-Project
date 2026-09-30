<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminStoreController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

/*
|--------------------------------------------------------------------------
| لوحة تحكم المدير
|--------------------------------------------------------------------------
| محمية بكلمة سر واحدة من .env عبر جلسة المتصفح.
| صفحة الدخول مقيّدة بـ 5 محاولات في الدقيقة لكل IP لمنع التخمين.
*/
Route::prefix('admin')->group(function () {

    Route::get('login', [AdminAuthController::class, 'showLogin'])->name('admin.login');

    Route::post('login', [AdminAuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('admin.login.attempt');

    Route::middleware('admin.auth')->group(function () {
        Route::post('logout', [AdminAuthController::class, 'logout'])->name('admin.logout');

        Route::get('/', [AdminStoreController::class, 'index'])->name('admin.stores.index');
        Route::post('stores', [AdminStoreController::class, 'store'])->name('admin.stores.store');
        Route::post('stores/{store}/extend', [AdminStoreController::class, 'extend'])->name('admin.stores.extend');
        Route::post('stores/{store}/reset-password', [AdminStoreController::class, 'resetPassword'])->name('admin.stores.resetPassword');
        Route::post('stores/{store}/suspend', [AdminStoreController::class, 'suspend'])->name('admin.stores.suspend');
        Route::post('stores/{store}/platform', [AdminStoreController::class, 'updatePlatform'])->name('admin.stores.updatePlatform');
    });
});
