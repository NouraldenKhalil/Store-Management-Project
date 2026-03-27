<?php

use App\Models\Category;
use App\Models\Store;
use App\Models\Unit;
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
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            $table->text('description')->nullable();
            $table->string('image', 255)->nullable();
            $table->integer('quantity');
            $table->double('price');
            $table->foreignIdFor(Category::class)->constrained()->cascadeOnUpdate();
            $table->foreignIdFor(Unit::class)->constrained()->cascadeOnUpdate();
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
        Schema::dropIfExists('products');
    }
};
