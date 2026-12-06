<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * سجل تعديلات الجرد: كل تغيير يدوي لكمية منتج يُحفظ بقيمته قبل وبعد،
 * فيظهر في حركة المنتج ولا تضيع البضاعة «بلا سبب».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->integer('old_quantity');
            $table->integer('new_quantity');
            $table->integer('difference');
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'product_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');
    }
};
