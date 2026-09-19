<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;
    use BelongsToStore;

    protected $fillable = [
        'contact_id',
        'bill_id',
        'value',
        'direction',
        'note',
        'created_at',
        'store_id'
    ];

    public $timestamps = false;

    public function contact() {
        return $this->belongsTo(Contact::class);
    }

    public function bill() {
        return $this->belongsTo(Bill::class);
    }
}
