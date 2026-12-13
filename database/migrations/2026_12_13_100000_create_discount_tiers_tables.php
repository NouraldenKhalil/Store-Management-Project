<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * شرائح الحسم: نسبة عامة لكل شريحة + نسب خاصة لبعض الأصناف، وكل زبون
 * يُربط بشريحة واحدة (أو بلا شريحة = السعر الطبيعي).
 *
 * الحسم يُطبَّق في التطبيق كحسم سطر عادي (bill_items.discount)، فلا يتغيّر
 * شيء في الفواتير أو التقارير، والفواتير القديمة تبقى كما بيعت.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->decimal('default_percent', 5, 2)->default(0);
            $table->timestamps();

            $table->unique(['store_id', 'name']);
        });

        Schema::create('discount_tier_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('discount_tier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->decimal('percent', 5, 2);
            $table->timestamps();

            $table->unique(['discount_tier_id', 'category_id']);
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->foreignId('discount_tier_id')->nullable()->after('type')
                ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discount_tier_id');
        });
        Schema::dropIfExists('discount_tier_rules');
        Schema::dropIfExists('discount_tiers');
    }
};
