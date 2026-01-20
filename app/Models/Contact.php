<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Contact extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'store_name',
        'phone_number',
        'address',
        'type',
    ];

    public function bills()
    {
        return $this->hasMany(Bill::class);
    }

    public function debts_value()
    {
        $debts_value = $this->bills()->sum('total_value') - $this->bills()->sum('paid_value');
        return round($debts_value, 2);
    }
}
