<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'contact_id',
        'value',
        'created_at',
        'store_id'
    ];

    public $timestamps = false;

    public function contact() {
        return $this->belongsTo(Contact::class);
    }
}
