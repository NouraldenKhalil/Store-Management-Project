<?php

namespace App\Http\Middleware;

use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\ResponseTrait;
use Symfony\Component\HttpFoundation\Response;
use Tymon\JWTAuth\Facades\JWTAuth;

class CheckActivationMiddleware
{
    use ApiResponseTrait;
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $store = JWTAuth::user();
        if ($store->expire_date <= now()) {
            // session_ended: علامة يقرأها التطبيق ليخرج المستخدم، بدل مطابقة
            // نصّ الرسالة العربية. النصّ نفسه لم يتغيّر فالنسخ القديمة
            // التي تطابقه تبقى تعمل.
            return $this->sendError(
                'انتهى اشتراكك بالنظام، يجب عليك تجديد الاشتراك.',
                403,
                ['session_ended' => true]
            );
        }
        return $next($request);
    }
}
