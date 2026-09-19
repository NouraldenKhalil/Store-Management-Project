<?php

namespace App\Models\Concerns;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;

/**
 * عزل المتاجر (§3.9): كل استعلام Eloquent على الموديل يُقيَّد بمتجر المستخدم الحالي.
 *
 * - اسم الـ scope: 'store' (للاستثناء عند الحاجة: withoutGlobalScope('store')).
 * - العمود مؤهَّل باسم الجدول ({table}.store_id) حتى لا يلتبس مع الـ joins.
 * - لا يفعل شيئاً إن كان Tenant::id() null (لوحة التحكم، الـ console، الطابور).
 *
 * لا يُطبَّق على Store: تحليل مستخدم الـ JWT يحمّل Store نفسه.
 */
trait BelongsToStore
{
    public static function bootBelongsToStore(): void
    {
        static::addGlobalScope('store', function (Builder $builder) {
            $storeId = Tenant::id();

            if ($storeId !== null) {
                $builder->where($builder->qualifyColumn('store_id'), $storeId);
            }
        });
    }
}
