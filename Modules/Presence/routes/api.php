<?php

declare(strict_types=1);

use App\Http\Middleware\SetLocaleMiddleware;
use Illuminate\Support\Facades\Route;
use Modules\Presence\Http\Controllers\UserStatusController;

// The write the mobile client queues while offline: `Idempotency-Key` makes a
// retried request answer from the first one instead of logging a second change.
Route::middleware(['api', SetLocaleMiddleware::class, 'auth:sanctum', 'active', 'idempotent'])
    ->put('api/v1/presence/status', [UserStatusController::class, 'store'])
    ->name('api.v1.presence.status');
