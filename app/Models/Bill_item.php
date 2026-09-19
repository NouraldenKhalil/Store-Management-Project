<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Bill_item extends Model
{
    use HasFactory;
    use BelongsToStore;

    protected $fillable = [
        'bill_id',
        'product_id',
        'quantity',
        'price',
        // حسم مبلغ لكامل السطر (§0.3)
        'discount',
        // تكلفة الوحدة لحظة البيع (§3.2)
        'cost',
        'store_id'
    ];

    public function bill() {
        return $this->belongsTo(Bill::class);
    }

    public function product() {
        return $this->belongsTo(Product::class);
    }
}
