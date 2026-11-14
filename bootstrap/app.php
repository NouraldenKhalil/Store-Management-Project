<?php

use App\Exceptions\Handler;
use App\Exceptions\NotAvailableDeleteException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'jwt.verify' => \App\Http\Middleware\VerifyJwtToken::class,
            'activation' => \App\Http\Middleware\CheckActivationMiddleware::class,
            'admin.auth' => \App\Http\Middleware\AdminAuthMiddleware::class,
            // منع تكرار طلبات الإنشاء عند إعادة الإرسال (Idempotency-Key) — بعد jwt.verify دائماً
            'idempotent' => \App\Http\Middleware\EnsureIdempotency::class,
            ]);

        // عزل المتاجر (§3.9): التحقق من التوكن يسبق ربط نماذج المسار (route model binding)،
        // فيُحمَّل {bill}/{contact}/... مقيّداً بمتجر صاحب التوكن. بدونه كان الربط يسبق المصادقة:
        // طلب بلا توكن يأخذ 401 لمعرّف موجود و404 لغير الموجود (كشف وجود السجلات)، وفي عملية
        // تخدم أكثر من طلب يُربط النموذج بمتجر الطلب السابق.
        $middleware->prependToPriorityList(
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\VerifyJwtToken::class
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->renderable(function (NotFoundHttpException $e) {
            return Handler::handleNotFoundHttpException($e);
        });
        $exceptions->renderable(function (NotAvailableDeleteException $e) {
            return Handler::handleNotAvailableDeleteException($e);

        });
    })->create();
