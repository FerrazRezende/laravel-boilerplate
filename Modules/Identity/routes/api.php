<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\MeController;
use App\Http\Middleware\SetLocaleMiddleware;
use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\Api\V1\AuthTokenController;

// SetLocaleMiddleware applies the signed-in user's language; this API has no
// session of its own to carry it.
Route::middleware(['api', SetLocaleMiddleware::class])
    ->prefix('api/v1/auth')
    ->name('api.v1.auth.')
    ->group(function () {
        Route::post('login', [AuthTokenController::class, 'login'])->name('login');

        Route::post('register', [AuthTokenController::class, 'register'])
            ->middleware('throttle:10,1')
            ->name('register');

        Route::post('logout', [AuthTokenController::class, 'logout'])
            ->middleware(['auth:sanctum', 'active'])
            ->name('logout');
    });

Route::middleware(['api', SetLocaleMiddleware::class, 'auth:sanctum', 'active'])
    ->get('api/v1/me', MeController::class)
    ->name('api.v1.me');
