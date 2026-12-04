<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\MeController;
use App\Http\Middleware\SetLocaleMiddleware;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\Api\V1\AuthTokenController;
use Modules\Identity\Http\Controllers\Api\V1\TokenController;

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

Route::middleware(['api', SetLocaleMiddleware::class, 'auth:sanctum', 'active'])
    ->prefix('api/v1/tokens')
    ->name('api.v1.tokens.')
    ->group(function () {
        Route::get('/', [TokenController::class, 'index'])->name('index');
        Route::delete('/', [TokenController::class, 'destroyOthers'])->name('destroy-others');
        Route::delete('{token}', [TokenController::class, 'destroy'])->whereNumber('token')->name('destroy');
    });

// The web authorises its channels with the session cookie; a packaged app has
// none, so it asks here with its token. Same channels, same callbacks.
Broadcast::routes([
    'prefix' => 'api/v1',
    'middleware' => ['api', SetLocaleMiddleware::class, 'auth:sanctum', 'active'],
]);
