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
        Schema::table('units', function (Blueprint $table) {
            $table->dropUnique('units_name_unique');
            $table->dropUnique('units_symbol_unique');

            $table->unique(['store_id', 'name']);
            $table->unique(['store_id', 'symbol']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->dropUnique(['store_id', 'name']);
            $table->dropUnique(['store_id', 'symbol']);

            $table->unique('name');
            $table->unique('symbol');
        });
    }
};
