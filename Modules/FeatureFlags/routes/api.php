<?php

use App\Http\Middleware\SetLocaleMiddleware;
use Illuminate\Support\Facades\Route;
use Modules\FeatureFlags\Http\Controllers\Api\V1\FeatureController;

/*
|--------------------------------------------------------------------------
| API v1 Routes
|--------------------------------------------------------------------------
|
| Public API for end users to check their feature flags.
|
*/

// SetLocaleMiddleware applies the signed-in user's language to this API, which
// has no session of its own to carry it.
Route::middleware(['auth:sanctum', 'active', SetLocaleMiddleware::class])
    ->prefix('api/v1')
    ->name('api.v1.')
    ->group(function () {
        Route::get('/features', [FeatureController::class, 'index'])->name('features.index');
        Route::get('/features/{feature}', [FeatureController::class, 'show'])->name('features.show');
    });
