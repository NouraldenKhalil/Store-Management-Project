<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * شريحة حسم: نسبة عامة + نسب خاصة لأصناف معيّنة.
 */
class DiscountTier extends Model
{
    use BelongsToStore;

    protected $fillable = ['store_id', 'name', 'default_percent'];

    protected $casts = ['default_percent' => 'float'];

    public function rules()
    {
        return $this->hasMany(DiscountTierRule::class);
    }

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }
}
