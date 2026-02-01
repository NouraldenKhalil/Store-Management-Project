<?php

use App\Http\Controllers\BillController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

Route::prefix('contact')->controller(ContactController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/search', 'search');
    Route::post('/store', 'store');
    Route::get('/{contact}', 'show');
    Route::post('/{contact}', 'update');
    Route::delete('/{contact}', 'destroy');
});

Route::prefix('category')->controller(CategoryController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/search', 'search');
    Route::post('/store', 'store');
    Route::post('/{category}', 'update');
    Route::delete('/{category}', 'destroy');
});

Route::prefix('unit')->controller(UnitController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/search', 'search');
    Route::post('/store', 'store');
    Route::post('/{unit}', 'update');
    Route::delete('/{unit}', 'destroy');
});

Route::prefix('product')->controller(ProductController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/search', 'search');
    Route::post('/store', 'store');
    Route::get('/{product}', 'show');
    Route::post('/{product}', 'update');
    Route::delete('/{product}', 'destroy');
});

Route::prefix('bill')->controller(BillController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/store', 'store');
    Route::get('/{bill}', 'show');
    Route::post('/{bill}', 'update');
    Route::delete('/{bill}', 'destroy');
});

Route::prefix('payment')->controller(PaymentController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/store', 'store');
    Route::delete('{payment}', 'destroy');
});
