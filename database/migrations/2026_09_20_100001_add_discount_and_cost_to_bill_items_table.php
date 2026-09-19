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
        Schema::table('bill_items', function (Blueprint $table) {
            // حسم مبلغ لكامل السطر: line_total = quantity × price − discount (§0.3)
            if (! Schema::hasColumn('bill_items', 'discount')) {
                $table->double('discount')->default(0)->after('price');
            }
            // تكلفة الوحدة لحظة البيع (§3.2) — null = غير معروفة
            if (! Schema::hasColumn('bill_items', 'cost')) {
                $table->double('cost')->nullable()->after('discount');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bill_items', function (Blueprint $table) {
            $table->dropColumn(['discount', 'cost']);
        });
    }
};
