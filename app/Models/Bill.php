<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Bill extends Model
{
    use HasFactory;
    use BelongsToStore;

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

    // مرتجعات قديمة مربوطة بالفاتورة (قبل 1.3.0) — المرتجع الجديد مستقل
    public function returns() {
        return $this->hasMany(BillReturn::class);
    }

    // الدفعة التلقائية للفاتورة المدفوعة (payments.bill_id)
    public function payment() {
        return $this->hasOne(Payment::class, 'bill_id');
    }

    /**
     * كل دفعات هذه الفاتورة.
     *
     * [payment] المفردة بقيت لأن `paid` تسأل عن الوجود فقط. أما الدفع بعد
     * الإنشاء (§6 من مواصفات 1.9) فيسمح بعدّة دفعات جزئية على الفاتورة
     * الواحدة، فالمتبقّي يحتاج مجموعها.
     */
    public function payments() {
        return $this->hasMany(Payment::class, 'bill_id');
    }
}
