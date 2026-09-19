<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BillReturnItem extends Model
{
    use HasFactory;
    use BelongsToStore;

    protected $fillable = [
        'bill_return_id',
        'product_id',
        'quantity',
        'price',
        // تكلفة الوحدة لحظة الحفظ (§3.2)
        'cost',
        'created_at',
        'store_id'
    ];

    // التاريخ يأتي من الفرونت (نفس نمط Bill و Payment)
    public $timestamps = false;

    public function billReturn() {
        return $this->belongsTo(BillReturn::class);
    }

    public function product() {
        return $this->belongsTo(Product::class);
    }
}
