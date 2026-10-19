<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هوية المحل المطبوعة على الفاتورة (§1 من مواصفات 2.0).
 *
 * حقول جديدة لا إعادة استعمال `name` و`phone_number`: هذان بيانات الحساب
 * التي ينشئها مدير النظام ويراها في لوحته، وما يُطبع على الفاتورة يملكه
 * صاحب المحل ويغيّره وحده.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('business_name')->nullable()->after('name');
            $table->string('business_phone')->nullable()->after('business_name');
            $table->string('business_address')->nullable()->after('business_phone');
            $table->string('logo')->nullable()->after('business_address');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn([
                'business_name',
                'business_phone',
                'business_address',
                'logo',
            ]);
        });
    }
};
