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

        } catch (JWTException $ex) {
            return $this->sendError('يجب عليك إعادة تسجيل دخول المتجر', 401);
        }

        return $next($request);
    }
}
