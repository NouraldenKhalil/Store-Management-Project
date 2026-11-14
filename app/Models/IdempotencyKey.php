<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * مفتاح منع تكرار طلب إنشاء (راجع App\Http\Middleware\EnsureIdempotency).
 *
 * لا يستعمل BelongsToStore عمداً: الـ middleware يقيّد بـ store_id صراحةً،
 * والتنظيف (model:prune) يعمل من الـ console بلا متجر.
 */
class IdempotencyKey extends Model
{
    use MassPrunable;

    const UPDATED_AT = null;

    /** مدة الاحتفاظ بالمفتاح: بعدها لا يُتوقَّع أن يعيد التطبيق إرسال الطلب نفسه. */
    public const RETENTION_DAYS = 30;

    protected $fillable = ['store_id', 'key', 'request_hash', 'response_status', 'response_body'];

    protected $casts = [
        'response_status' => 'integer',
    ];

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(self::RETENTION_DAYS));
    }
}
