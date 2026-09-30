<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Tymon\JWTAuth\Contracts\JWTSubject;

class Store extends Authenticatable implements JWTSubject
{
    use Notifiable, HasFactory;
    protected $guarded = [];

    protected $casts = [
        'expire_date' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $hidden = [
        'password'
    ];

    /** المنصّات التي يقبلها الخادم في الطلبات (§2 من مواصفات 1.6). */
    public const PLATFORMS = ['desktop', 'mobile'];

    /** قيم عمود `allowed_platforms` ونصّها العربي في لوحة الإدارة (§5). */
    public const PLATFORM_LABELS = [
        'both' => 'كمبيوتر وجوال',
        'desktop' => 'كمبيوتر فقط',
        'mobile' => 'جوال فقط',
    ];

    /**
     * هل يُسمح لهذا الحساب بالدخول من [$platform]؟
     *
     * مصدر الحقيقة الوحيد للقاعدة: يستعمله فحصُ تسجيل الدخول وفحصُ كل طلب
     * في `VerifyJwtToken` معاً، فلا ينحرف أحدهما عن الآخر.
     */
    public function allowsPlatform(string $platform): bool
    {
        return $this->allowed_platforms === 'both'
            || $this->allowed_platforms === $platform;
    }

    /**
     * نصّ الرفض العربي الموافق لقيد هذا الحساب (§3).
     *
     * يُستدعى فقط بعد أن يرفض [allowsPlatform]، أي حين يكون القيد
     * `desktop` أو `mobile` — و`both` لا يرفض شيئاً.
     */
    public function platformDenialMessage(): string
    {
        return $this->allowed_platforms === 'desktop'
            ? 'هذا الحساب مسموح له بالدخول من الكمبيوتر فقط'
            : 'هذا الحساب مسموح له بالدخول من الجوال فقط';
    }

    // Rest omitted for brevity

    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     *
     * @return mixed
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims()
    {
        return [];
    }

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }

    public function bills()
    {
        return $this->hasMany(Bill::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}
