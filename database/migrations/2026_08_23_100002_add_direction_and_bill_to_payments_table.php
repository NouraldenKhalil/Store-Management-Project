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
        Schema::table('payments', function (Blueprint $table) {
            $table->enum('direction', ['قبض', 'دفع'])->default('قبض')->after('value');
            $table->foreignId('bill_id')->nullable()->after('contact_id')
                ->constrained('bills')->cascadeOnUpdate()->cascadeOnDelete();
        });

        DB::statement("
            UPDATE payments p
            JOIN contacts c ON c.id = p.contact_id
            SET p.direction = CASE WHEN c.type = 'مورد' THEN 'دفع' ELSE 'قبض' END
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['bill_id']);
            $table->dropColumn(['bill_id', 'direction']);
        });
    }
};
