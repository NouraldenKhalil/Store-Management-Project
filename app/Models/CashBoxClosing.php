<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * إغلاق فترة صندوق (§1 من مواصفات 1.9).
 *
 * نقطة فاصلة لا عملية حذف: الصندوق بعدها يُحسب من `closed_at`، وكل
 * السجلات تبقى كما هي وتُقرأ بفتح الفترة المؤرشفة.
 */
class CashBoxClosing extends Model
{
    use BelongsToStore;

    protected $fillable = ['name', 'closed_at', 'balance', 'note', 'store_id'];

    protected $casts = [
        'closed_at' => 'datetime',
        'balance' => 'float',
    ];
}
