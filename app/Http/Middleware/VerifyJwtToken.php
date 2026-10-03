<?php

namespace App\Http\Middleware;

use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Facades\JWTAuth;

class VerifyJwtToken
{
    use ApiResponseTrait;
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $store = JWTAuth::parseToken()->authenticate();

            if (! $store) {
                return $this->sendError('يجب عليك إعادة تسجيل دخول المتجر', 401);
            }

            $payload = JWTAuth::parseToken()->getPayload();

            if ($payload->get('token_version') != $store->token_version) {
                return $this->sendError('Session expired', 401);
            }

            $platform = $payload->get('platform');

            // توكن لا يعلن منصّته (أُصدر قبل 1.6، أو من عميل لا يرسلها)
            // **يمرّ دائماً**. رفضُه كان يقفل حسابات عاملة: التطبيق يحفظ
            // التوكن داخل قيد المتجر ولا يعيد تسجيل الدخول من تلقائه، فلا
            // التحديث يصلحه ولا المستخدم يفهم سببه.
            //
            // الأثر المقبول: القيد لا يسري إلا على العملاء الذين يعلنون
            // منصّتهم (1.6 فأحدث). ومن لا يعلنها لا يُقيَّد.
            if ($platform && ! $store->allowsPlatform($platform)) {
                // تُقرأ الصلاحية من المتجر المحمَّل الآن، فتغييرُها من لوحة
                // الإدارة يسري من أول طلب بلا رفع token_version.
                return $this->sendError(
                    $store->platformDenialMessage(),
                    403,
                    ['session_ended' => true]
                );
            }

        } catch (JWTException $ex) {
            return $this->sendError('يجب عليك إعادة تسجيل دخول المتجر', 401);
        }

        return $next($request);
    }
}
