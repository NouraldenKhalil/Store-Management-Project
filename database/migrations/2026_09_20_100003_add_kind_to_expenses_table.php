<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('expenses', 'kind')) {
            return;
        }

        Schema::table('expenses', function (Blueprint $table) {
            // نفس قيم App\enums\ExpenseKind — مكتوبة حرفياً حتى لا تتغيّر الهجرة بتغيّر الـ enum
            // السحب حركة خروج من الصندوق وليس مصروفاً (§3.8)
            $table->enum('kind', ['مصروف', 'سحب'])->default('مصروف')->after('note');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
