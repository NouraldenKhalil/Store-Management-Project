<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * تعديل جرد واحد: الكمية قبل وبعد والفرق (موجب = زيادة، سالب = نقص).
 */
class StockAdjustment extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id',
        'product_id',
        'old_quantity',
        'new_quantity',
        'difference',
        'note',
    ];

    protected $casts = [
        'old_quantity' => 'integer',
        'new_quantity' => 'integer',
        'difference' => 'integer',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
