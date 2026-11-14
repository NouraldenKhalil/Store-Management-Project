<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * رمز وحدة القياس صار اختيارياً: يكفي اسم الوحدة («كيلو»).
 *
 * الفهرس الفريد (store_id, symbol) يبقى: MySQL يسمح بعدة NULL فيه، فالوحدات
 * بلا رمز لا تتصادم، والرمز المُدخَل يبقى فريداً داخل المحل.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->string('symbol', 50)->nullable()->change();
        });
    }

    public function down(): void
    {
        // الوحدات بلا رمز تأخذ اسمها رمزاً قبل إعادة القيد.
        DB::table('units')->whereNull('symbol')->update(['symbol' => DB::raw('name')]);

        Schema::table('units', function (Blueprint $table) {
            $table->string('symbol', 50)->nullable(false)->change();
        });
    }
};
