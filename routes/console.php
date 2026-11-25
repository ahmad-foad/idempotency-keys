<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Delete expired idempotency keys every day.
\Illuminate\Support\Facades\Schedule::command('model:prune', ['--model' => [\App\Models\IdempotencyKey::class]])->daily();
