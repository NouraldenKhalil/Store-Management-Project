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

            if (! $platform) {
                // توكن أُصدر قبل 1.6. التطبيق يحفظ التوكن دائماً ولا يعيد
                // تسجيل الدخول من تلقائه، فرفضُه هنا يعني إجبار كل مستخدم
                // قائم على حذف متجره وإضافته. لذلك يمرّ ما دام الحساب غير
                // مقيّد — القيد لا معنى له أصلاً حين تكون المنصّتان مسموحتين.
                //
                // أما الحساب المقيّد فلا سبيل لمعرفة منصّة جهازه من توكن لا
                // يعلنها، فيلزم تسجيل دخول جديد. `reauth_required` تُعلم
                // التطبيق أن يُسقط التوكن الميت بدل أن يدور في حلقة رفض.
                if ($store->allowed_platforms !== 'both') {
                    return $this->sendError(
                        'انتهت الجلسة، سجّل الدخول من جديد',
                        401,
                        ['session_ended' => true, 'reauth_required' => true]
                    );
                }
            } elseif (! $store->allowsPlatform($platform)) {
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
