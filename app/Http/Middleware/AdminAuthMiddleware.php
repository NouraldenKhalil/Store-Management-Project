<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * يحمي لوحة التحكم ونقاط إدارة الحسابات.
 *
 * يعتمد على جلسة المتصفح: تسجيل الدخول يضع العلم أدناه في الجلسة،
 * وهذا الوسيط يرفض أي طلب لا يحمله.
 */
class AdminAuthMiddleware
{
    public const SESSION_KEY = 'admin_authenticated';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->get(self::SESSION_KEY) !== true) {
            // طلبات الـ API تتوقع JSON لا صفحة تحويل
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'error_message' => 'هذه العملية متاحة لمدير النظام فقط',
                    'status_code' => 401,
                ], 401);
            }

            return redirect()->route('admin.login');
        }

        return $next($request);
    }
}
