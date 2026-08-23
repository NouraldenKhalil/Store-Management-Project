<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE contacts MODIFY COLUMN type ENUM('زبون','مورد','زبون ومورد') NOT NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("UPDATE contacts SET type = 'زبون' WHERE type = 'زبون ومورد'");
        DB::statement("ALTER TABLE contacts MODIFY COLUMN type ENUM('زبون','مورد') NOT NULL");
    }
};
