<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // المرتجع الجديد مستقل عن الفاتورة (§3.6): bill_id = null.
        // SQL خام حتى يبقى الـ FK (bill_returns_bill_id_foreign) كما هو.
        DB::statement('ALTER TABLE bill_returns MODIFY bill_id BIGINT UNSIGNED NULL');

        if (! Schema::hasColumn('bill_return_items', 'cost')) {
            Schema::table('bill_return_items', function (Blueprint $table) {
                // تكلفة الوحدة لحظة الحفظ (§3.2)
                $table->double('cost')->nullable()->after('price');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // المخطط القديم لا يستطيع تمثيل المرتجع المستقل. حذفه بصمت يضيّع أثره
        // على الرصيد والمخزون، لذلك نرفض التراجع بدل إتلاف البيانات.
        $standalone = DB::table('bill_returns')->whereNull('bill_id')->count();
        if ($standalone > 0) {
            throw new RuntimeException(
                "Cannot roll back: {$standalone} standalone bill_returns (bill_id IS NULL) exist. "
                . 'Delete them through the API first so their stock/balance effects are reversed.'
            );
        }

        if (Schema::hasColumn('bill_return_items', 'cost')) {
            Schema::table('bill_return_items', function (Blueprint $table) {
                $table->dropColumn('cost');
            });
        }

        DB::statement('ALTER TABLE bill_returns MODIFY bill_id BIGINT UNSIGNED NOT NULL');
    }
};
