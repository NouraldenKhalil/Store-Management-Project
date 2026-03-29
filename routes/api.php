<?php

use App\Http\Controllers\BillController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

Route::prefix('account')->controller(StoreController::class)->group(function () {
    Route::get('', 'index');
    Route::post('', 'create');
    Route::post('/reset-password/{store}', 'resetPassword');
    Route::post('/reactive-account/{store}', 'reactive');
    Route::post('/login', 'login');
    Route::post('/logout', 'logout')->middleware('jwt.verify');


});
Route::prefix('contact')->middleware(['jwt.verify', 'activation'])->controller(ContactController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/search', 'search');
    Route::post('/store', 'store');
    Route::get('/{contact}', 'show');
    Route::post('/{contact}', 'update');
    Route::delete('/{contact}', 'destroy');
});

Route::prefix('category')->middleware(['jwt.verify', 'activation'])->controller(CategoryController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/search', 'search');
    Route::post('/store', 'store');
    Route::post('/{category}', 'update');
    Route::delete('/{category}', 'destroy');
});

Route::prefix('unit')->middleware(['jwt.verify', 'activation'])->controller(UnitController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/search', 'search');
    Route::post('/store', 'store');
    Route::post('/{unit}', 'update');
    Route::delete('/{unit}', 'destroy');
});

Route::prefix('product')->middleware(['jwt.verify', 'activation'])->controller(ProductController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/search', 'search');
    Route::post('/store', 'store');
    Route::get('/{product}', 'show');
    Route::post('/{product}', 'update');
    Route::delete('/{product}', 'destroy');
});

Route::prefix('bill')->middleware(['jwt.verify', 'activation'])->controller(BillController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/store', 'store');
    Route::get('/{bill}', 'show');
    Route::post('/{bill}', 'update');
    Route::delete('/{bill}', 'destroy');
});

Route::prefix('payment')->middleware(['jwt.verify', 'activation'])->controller(PaymentController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/store', 'store');
    Route::delete('{payment}', 'destroy');
});

Route::get('report', [ReportController::class, 'getReport'])->middleware(['jwt.verify', 'activation']);
