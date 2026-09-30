<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المنصّات المسموح للحساب بالدخول منها (§1 من مواصفات 1.6).
 *
 * `enum` مقصود لا عمودان منطقيان: الحالات الثلاث المطلوبة حرفياً، وحالة
 * «لا حاسوب ولا جوال» غير قابلة للوجود أصلاً. كل الحسابات القائمة تأخذ
 * `both` فلا يتغيّر عليها شيء.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->enum('allowed_platforms', ['both', 'desktop', 'mobile'])
                ->default('both')
                ->after('expire_date');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn('allowed_platforms');
        });
    }
};
