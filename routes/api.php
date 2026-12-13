<?php

use App\Http\Controllers\BackupController;
use App\Http\Controllers\BillController;
use App\Http\Controllers\BillReturnController;
use App\Http\Controllers\CashBoxController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\OpeningBalanceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

Route::prefix('account')->controller(StoreController::class)->group(function () {
    // مسارات إدارة الحسابات: كانت مفتوحة للعموم بلا أي مصادقة، فكان بإمكان
    // أي شخص قراءة كل المتاجر أو تصفير كلمة سر أي متجر أو تمديد اشتراكه.
    // صارت الآن خلف جلسة مدير النظام نفسها التي تحمي لوحة التحكم.
    // ('web' لازمة هنا لأن مسارات الـ API في لارافيل بلا جلسات افتراضياً)
    Route::middleware(['web', 'admin.auth'])->group(function () {
        Route::get('', 'index');
        Route::post('', 'create');
        Route::post('/reset-password/{store}', 'resetPassword');
        Route::post('/reactive-account/{store}', 'reactive');
    });

    // دخول وخروج المتاجر — عامة بطبيعتها
    Route::post('/login', 'login');
    Route::post('/logout', 'logout')->middleware('jwt.verify');

    // هوية المحل المطبوعة — يملكها صاحب المحل وحده (§1.3 من مواصفات 2.0)
    Route::middleware(['jwt.verify', 'activation'])->group(function () {
        Route::get('/profile', 'profile');
        Route::post('/profile', 'updateProfile');
    });
});
Route::prefix('contact')->middleware(['jwt.verify', 'activation'])->controller(ContactController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/search', 'search');
    Route::post('/store', 'store');
    Route::get('/{contact}/product-search', 'productSearch');
    Route::get('/{contact}/statement', 'statement');
    Route::get('/{contact}', 'show');
    Route::post('/{contact}', 'update');
    Route::delete('/{contact}', 'destroy');
});

// شرائح الحسم — نسبة عامة + نسب أصناف، تُطبَّق تلقائياً في فواتير زبائنها.
Route::prefix('discount-tier')->middleware(['jwt.verify', 'activation'])->controller(\App\Http\Controllers\DiscountTierController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/store', 'store');
    Route::post('/{discountTier}', 'update');
    Route::delete('/{discountTier}', 'destroy');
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
    // قبل '/{product}' عمداً: وإلا التقط مسارُ التعديل الكلمةَ bulk-prices
    // كمعرّف منتج فأعطى 404.
    Route::post('/bulk-prices', 'bulkPrices');
    Route::post('/stock-count', 'stockCount');
    Route::get('/{product}/movements', 'movements');
    Route::get('/{product}', 'show');
    Route::post('/{product}', 'update');
    Route::delete('/{product}', 'destroy');
});

Route::prefix('bill')->middleware(['jwt.verify', 'activation'])->controller(BillController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/store', 'store')->middleware('idempotent');
    Route::get('/{bill}', 'show');
    Route::post('/{bill}', 'update');
    Route::post('/{bill}/note', 'updateNote');
    Route::delete('/{bill}', 'destroy');
});

Route::prefix('payment')->middleware(['jwt.verify', 'activation'])->controller(PaymentController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/store', 'store')->middleware('idempotent');
    Route::delete('{payment}', 'destroy');
});

Route::prefix('expense')->middleware(['jwt.verify', 'activation'])->controller(ExpenseController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/store', 'store');
    Route::post('/{expense}', 'update');
    Route::delete('/{expense}', 'destroy');
});

Route::prefix('bill-return')->middleware(['jwt.verify', 'activation'])->controller(BillReturnController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/store', 'store')->middleware('idempotent');
    Route::get('/{billReturn}', 'show');
    Route::delete('/{billReturn}', 'destroy');
});

Route::prefix('opening-balance')->middleware(['jwt.verify', 'activation'])->controller(OpeningBalanceController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/store', 'store');
    Route::delete('/{openingBalance}', 'destroy');
});

Route::prefix('cash-box')->middleware(['jwt.verify', 'activation'])->controller(CashBoxController::class)->group(function () {
    Route::get('/', 'index');
    // قبل '/closings/{closing}' ترتيباً طبيعياً؛ لا تعارض لأن المسارين
    // مختلفا الطريقة والعمق.
    Route::get('/closings', 'closings');
    Route::post('/closings', 'close');
    Route::get('/closings/{closing}', 'showClosing');
});

Route::get('report', [ReportController::class, 'getReport'])->middleware(['jwt.verify', 'activation']);
Route::get('report/profits', [ReportController::class, 'profits'])->middleware(['jwt.verify', 'activation']);

// الإحصائيات (قراءة فقط) — المسارات الثابتة قبل '/products/{product}/customers'
Route::prefix('stats')->middleware(['jwt.verify', 'activation'])->controller(StatisticsController::class)->group(function () {
    Route::get('/overview', 'overview');
    Route::get('/products/top', 'topProducts');
    Route::get('/products/movement', 'productsMovement');
    Route::get('/products/{product}/customers', 'productCustomers');
    Route::get('/customers/top', 'topCustomers');
    Route::get('/customers/compare', 'compareCustomers');
    Route::get('/suppliers/{contact}/products', 'supplierProducts');
});

// نسخة احتياطية كاملة لبيانات المتجر (قراءة فقط)
Route::get('backup', [BackupController::class, 'backup'])->middleware(['jwt.verify', 'activation']);
