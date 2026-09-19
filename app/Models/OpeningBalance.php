<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * قيد رصيد سابق لجهة اتصال (§3.7).
 * value موقّعة وفق §0.1: موجب = له · سالب = عليه. أثرها: debts_value += value.
 */
class OpeningBalance extends Model
{
    use HasFactory;
    use BelongsToStore;

    protected $fillable = [
        'contact_id',
        'value',
        'note',
        'created_at',
        'store_id'
    ];

    // التاريخ يأتي من الفرونت (نفس نمط Payment)
    public $timestamps = false;

    public function contact() {
        return $this->belongsTo(Contact::class);
    }
}
