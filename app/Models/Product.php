<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory;
    use SoftDeletes;
    use BelongsToStore;

    protected $fillable = [
        'name',
        'description',
        'image',
        // باركود المنتج — اختياري، فريد داخل المتجر الواحد (§1.1)
        'barcode',
        'quantity',
        'price',
        // سعر التكلفة = صافي سعر الوحدة في أحدث سطر شراء (§2.1)
        'cost_price',
        'category_id',
        'unit_id',
        'store_id'
    ];

    public function category() {
        return $this->belongsTo(Category::class);
    }

    public function unit() {
        return $this->belongsTo(Unit::class);
    }

    public function billItems() {
        return $this->hasMany(Bill_item::class);
    }

    public function billReturnItems() {
        return $this->hasMany(BillReturnItem::class);
    }
}
