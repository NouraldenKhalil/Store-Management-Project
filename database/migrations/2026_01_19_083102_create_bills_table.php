<?php

use App\enums\BillStatus;
use App\enums\BillType;
use App\Models\Contact;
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
        Schema::create('bills', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Contact::class)->nullable()->constrained()->cascadeOnUpdate();
            $table->enum('type', BillType::values());
            $table->double('total_value');
            $table->double('paid_value')->default(0);
            $table->enum('status', BillStatus::values())->default('لم يتم الدفع');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bills');
    }
};
