<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * سعر صرف الدولار بالليرة السورية — للعرض والطباعة فقط.
 *
 * لا يدخل في أي حساب: كل المبالغ في النظام بالدولار. يُحفظ مع هوية المحل
 * لتطبع كل أجهزة المحل بالسعر نفسه. null = لم يُحدَّد (الطباعة بالليرة معطّلة).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->decimal('exchange_rate', 18, 4)->nullable()->after('logo');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn('exchange_rate');
        });
    }
};
