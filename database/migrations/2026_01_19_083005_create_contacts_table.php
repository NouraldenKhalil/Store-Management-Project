<?php

use App\enums\ContactType;
use App\Models\Store;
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
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('store_name', 50)->nullable();
            $table->string('phone_number', 20);
            $table->string('address', 100);
            $table->enum('type', ContactType::values());
            $table->double('debts_value')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->foreignIdFor(Store::class)->constrained()->cascadeOnUpdate()->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
