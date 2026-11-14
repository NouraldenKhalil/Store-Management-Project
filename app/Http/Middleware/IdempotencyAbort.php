<?php

namespace App\Http\Middleware;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * يحمل استجابة غير ناجحة للخروج من DB::transaction (فتتراجع المعاملة) دون أن تُحفظ.
 *
 * @internal
 */
final class IdempotencyAbort extends RuntimeException
{
    public function __construct(public readonly Response $response)
    {
        parent::__construct('Idempotent request not persisted: non-2xx response.');
    }
}
