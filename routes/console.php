<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// حذف مفاتيح منع التكرار الأقدم من 30 يوماً (IdempotencyKey::prunable)
Schedule::command('model:prune', ['--model' => [\App\Models\IdempotencyKey::class]])->daily();
