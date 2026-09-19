<?php

namespace App\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use Throwable;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * المتجر الحالي (المستأجر) — مصدر واحد لعزل بيانات المتاجر (§3.9).
 *
 * يُستعمل من الـ global scope في BelongsToStore، ومن قواعد التحقق
 * exists/unique على كل جدول فيه store_id.
 */
class Tenant
{
    /**
     * معرّف المتجر المسجَّل دخوله، أو null إن لم يوجد مستخدم
     * (لوحة التحكم، الـ console، الطابور) أو عند أي استثناء.
     * لا يرمي أبداً.
     */
    public static function id(): ?int
    {
        try {
            $id = JWTAuth::user()?->getKey();
        } catch (Throwable) {
            return null;
        }

        return $id === null ? null : (int) $id;
    }

    /**
     * قاعدة exists مقيّدة بالمتجر الحالي.
     */
    public static function exists(string $table, string $column = 'id'): Exists
    {
        return Rule::exists($table, $column)->where('store_id', self::id());
    }

    /**
     * قاعدة unique مقيّدة بالمتجر الحالي.
     * للتعديل: Tenant::unique('contacts', 'name')->ignore($contact->id)
     */
    public static function unique(string $table, string $column): Unique
    {
        return Rule::unique($table, $column)->where('store_id', self::id());
    }
}
