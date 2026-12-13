<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * نسبة حسم صنف معيّن داخل شريحة — تتقدّم على النسبة العامة.
 */
class DiscountTierRule extends Model
{
    use BelongsToStore;

    protected $fillable = ['store_id', 'discount_tier_id', 'category_id', 'percent'];

    protected $casts = ['percent' => 'float'];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }
}
