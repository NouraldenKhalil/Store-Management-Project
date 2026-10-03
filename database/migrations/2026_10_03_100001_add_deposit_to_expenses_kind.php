<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * نوع ثالث لحركات الصندوق: إيداع (§2 من مواصفات 1.9).
 *
 * `change()` على عمود enum يحتاج doctrine/dbal، فيُعدَّل بجملة خام.
 * الجدول اسمه `expenses` لكنه عملياً دفتر حركات الصندوق — «سحب» فيه
 * منذ 1.3.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            "ALTER TABLE `expenses` MODIFY `kind` ENUM('مصروف','سحب','إيداع') NOT NULL DEFAULT 'مصروف'"
        );
    }

    public function down(): void
    {
        // أي إيداع قائم يصير سحباً حتى لا تفشل الجملة على قيمة خارج القائمة.
        DB::table('expenses')->where('kind', 'إيداع')->update(['kind' => 'سحب']);

        DB::statement(
            "ALTER TABLE `expenses` MODIFY `kind` ENUM('مصروف','سحب') NOT NULL DEFAULT 'مصروف'"
        );
    }
};
