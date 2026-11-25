<?php

use App\Http\Controllers\PaymentController;
use App\Http\Middleware\EnsureIdempotency;
use Illuminate\Support\Facades\Route;

// ❌ BEFORE: no protection. Every retry / double click creates a new charge.
Route::post('/unsafe/payments', [PaymentController::class, 'store']);

// ✅ AFTER: same controller, protected by the Idempotency-Key middleware.
Route::post('/payments', [PaymentController::class, 'store'])
    ->middleware(EnsureIdempotency::class);

Route::get('/payments', [PaymentController::class, 'index']);
Route::delete('/demo/reset', [PaymentController::class, 'reset']);
