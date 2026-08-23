<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Bill extends Model
{
    use HasFactory;

    protected $fillable = [
        'contact_id',
        'type',
        'total_value',
        'note',
        'created_at',
        'store_id'
    ];

    public $timestamps = false;

    public function contact() {
        return $this->belongsTo(Contact::class);
    }

    public function bill_items() {
        return $this->hasMany(Bill_item::class);
    }

    public function returns() {
        return $this->hasMany(BillReturn::class);
    }
}
