<?php

namespace App\Http\Middleware;

use App\Models\IdempotencyKey;
use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * منع تكرار طلبات الإنشاء (فاتورة، دفعة، مرتجع) عند إعادة الإرسال التلقائية.
 *
 * التطبيق يرسل `Idempotency-Key: <uuid>`؛ الترويسة اختيارية (النسخ القديمة لا ترسلها،
 * وبدونها السلوك كما كان تماماً).
 *
 * - أول طلب بالمفتاح: يُنفَّذ عادياً، وإن كانت الاستجابة 2xx يُحفظ المفتاح مع الحالة
 *   والجسم في **نفس معاملة** العملية: إما أن تُحفظ الفاتورة والمفتاح معاً أو لا شيء.
 * - تكرار المفتاح نفسه بالطلب نفسه: لا يُنفَّذ شيء، تُعاد الاستجابة الأصلية حرفياً
 *   مع الترويسة `Idempotent-Replayed: true`.
 * - الاستجابات غير الناجحة لا تُحفظ، فإعادة المحاولة بالمفتاح نفسه تُنفَّذ من جديد.
 * - المفتاح نفسه بطلب مختلف (طريقة + مسار + جسم) → 422.
 *
 * يجب أن يأتي بعد jwt.verify (المفتاح مقيّد بالمتجر)، وقبل التحقق من الطلب (FormRequest):
 * إعادة فاتورة زبون خاص استهلكت كل المخزون كانت ستفشل بـ«الكمية غير كافية» بدل أن تُعاد.
 */
class EnsureIdempotency
{
    use ApiResponseTrait;

    public const HEADER = 'Idempotency-Key';

    public const REPLAY_HEADER = 'Idempotent-Replayed';

    private const KEY_PATTERN = '/^[A-Za-z0-9_-]{16,64}$/';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->headers->has(self::HEADER)) {
            return $next($request);
        }

        $key = trim((string) $request->header(self::HEADER));
        if (! preg_match(self::KEY_PATTERN, $key)) {
            return $this->sendError('مفتاح الطلب غير صالح', 422);
        }

        $storeId = (int) JWTAuth::user()->id;
        $hash = $this->requestHash($request);

        try {
            return DB::transaction(function () use ($request, $next, $storeId, $key, $hash) {
                // أولاً: حجز المفتاح. الفهرس الفريد (store_id, key) يجعل طلباً متزامناً بالمفتاح
                // نفسه ينتظر قفل هذا الصف حتى تنتهي هذه المعاملة، ثم يأخذ خطأ التكرار فيُعيد
                // الاستجابة المحفوظة (أو ينفَّذ هو إن تراجعت هذه).
                $row = IdempotencyKey::create([
                    'store_id' => $storeId,
                    'key' => $key,
                    'request_hash' => $hash,
                ]);

                $response = $next($request);

                // الاستثناءات داخل المتحكم تتحوّل إلى استجابة قبل أن تصل هنا، ومعاملة
                // المستودع الداخلية (savepoint) تراجعت بالفعل. الاستجابة غير الناجحة لا تُحفظ:
                // نرمي لنتراجع عن المعاملة الخارجية (وصف المفتاح معها) ثم نعيدها كما هي.
                if (! $response->isSuccessful()) {
                    throw new IdempotencyAbort($response);
                }

                $row->forceFill([
                    'response_status' => $response->getStatusCode(),
                    'response_body' => (string) $response->getContent(),
                ])->save();

                return $response;
            });
        } catch (IdempotencyAbort $abort) {
            return $abort->response;
        } catch (QueryException $e) {
            if (! $this->isDuplicateKey($e)) {
                throw $e;
            }

            return $this->replay($storeId, $key, $hash);
        }
    }

    private function replay(int $storeId, string $key, string $hash): Response
    {
        $existing = IdempotencyKey::where('store_id', $storeId)->where('key', $key)->first();

        if (! $existing) {
            // تراجعت المعاملة الأخرى بين خطأ التكرار وهذه القراءة: يعيد التطبيق المحاولة.
            return $this->sendError('الطلب قيد المعالجة، أعد المحاولة بعد قليل', 409);
        }

        if (! hash_equals($existing->request_hash, $hash)) {
            return $this->sendError('مفتاح الطلب مستخدم لطلب مختلف', 422);
        }

        if ($existing->response_status === null || $existing->response_body === null) {
            return $this->sendError('الطلب قيد المعالجة، أعد المحاولة بعد قليل', 409);
        }

        return JsonResponse::fromJsonString(
            $existing->response_body,
            $existing->response_status,
            [self::REPLAY_HEADER => 'true']
        );
    }

    /**
     * بصمة الطلب: الطريقة + المسار + الجسم بصيغة قانونية (مفاتيح مرتّبة)،
     * حتى لا يختلف الطلب نفسه بترتيب الحقول.
     */
    private function requestHash(Request $request): string
    {
        $payload = [
            'method' => strtoupper($request->method()),
            'path' => '/' . ltrim($request->path(), '/'),
            'body' => $this->canonicalize($request->input()),
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(fn ($item) => $this->canonicalize($item), $value);
    }

    private function isDuplicateKey(QueryException $e): bool
    {
        // MySQL: SQLSTATE 23000 / رمز 1062. SQLite: 23000 أيضاً مع "UNIQUE constraint failed".
        $driverCode = $e->errorInfo[1] ?? null;

        return (int) $driverCode === 1062
            || ($e->getCode() === '23000' && str_contains(strtolower($e->getMessage()), 'unique'));
    }
}
