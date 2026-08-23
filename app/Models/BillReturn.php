<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BillReturn extends Model
{
    use HasFactory;

    protected $fillable = [
        'bill_id',
        'contact_id',
        'total_value',
        'refund_method',
        'note',
        'created_at',
        'store_id'
    ];

    // التاريخ يأتي من الفرونت (نفس نمط Bill و Payment)
    public $timestamps = false;

    public function bill() {
        return $this->belongsTo(Bill::class);
    }

    public function contact() {
        return $this->belongsTo(Contact::class);
    }

    public function items() {
        return $this->hasMany(BillReturnItem::class);
    }
}
