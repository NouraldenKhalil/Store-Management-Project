<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BillReturn extends Model
{
    use HasFactory;
    use BelongsToStore;

    protected $fillable = [
        // null للمرتجع المستقل (1.3.0) — غير null للمرتجعات القديمة المربوطة بفاتورة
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
