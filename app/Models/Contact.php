<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contact extends Model
{
    use HasFactory;
    use SoftDeletes;
    use BelongsToStore;

    // opening_balance لم يعد عموداً — صار قيوداً في opening_balances (§1 هجرة 06)
    protected $fillable = [
        'name',
        'store_name',
        'phone_number',
        'address',
        'type',
        // شريحة الحسم — null = السعر الطبيعي
        'discount_tier_id',
        'debts_value',
        'store_id'
    ];

    public function bills()
    {
        return $this->hasMany(Bill::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function openingBalances()
    {
        return $this->hasMany(OpeningBalance::class);
    }

    public function billReturns()
    {
        return $this->hasMany(BillReturn::class);
    }
}
