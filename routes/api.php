<?php

use App\Http\Controllers\ContactController;
use Illuminate\Support\Facades\Route;

Route::prefix('contact')->controller(ContactController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/search', 'search');
    Route::post('/store', 'store');
    Route::get('/{contact}', 'show');
    Route::post('/{contact}', 'update');
    Route::delete('/{contact}', 'destroy');
});
