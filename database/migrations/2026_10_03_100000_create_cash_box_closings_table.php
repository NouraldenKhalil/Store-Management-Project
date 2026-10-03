<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * إغلاق فترة الصندوق (§1 من مواصفات 1.9).
 *
 * الصندوق محسوب لا مخزَّن، فـ«التصفير» نقطة بداية جديدة لا ضبطُ رقم ولا
 * حذفُ سجلات. كل إغلاق لقطة مسمّاة بلحظة معيّنة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_box_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->dateTime('closed_at');
            // لقطة مخزَّنة عمداً: لو حُذفت حركة قديمة لاحقاً يبقى الرقم
            // المُعلَن عند الإغلاق كما أُعلن.
            $table->decimal('balance', 15, 2);
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'closed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_box_closings');
    }
};
