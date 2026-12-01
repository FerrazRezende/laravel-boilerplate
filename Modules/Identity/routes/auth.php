<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\AuthenticatedSessionController;
use Modules\Identity\Http\Controllers\ConfirmablePasswordController;
use Modules\Identity\Http\Controllers\EmailVerificationNotificationController;
use Modules\Identity\Http\Controllers\EmailVerificationPromptController;
use Modules\Identity\Http\Controllers\InvitationController;
use Modules\Identity\Http\Controllers\NewPasswordController;
use Modules\Identity\Http\Controllers\PasswordController;
use Modules\Identity\Http\Controllers\PasswordResetLinkController;
use Modules\Identity\Http\Controllers\RegisteredUserController;
use Modules\Identity\Http\Controllers\VerifyEmailController;

Route::middleware('guest')->group(function () {
    // Off in config/auth.php means the routes do not exist at all, so
    // Route::has('register') hides the link on the landing and login pages.
    if (config('auth.registration')) {
        Route::get('register', [RegisteredUserController::class, 'create'])
            ->name('register');

        Route::post('register', [RegisteredUserController::class, 'store']);
    }

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});

// Deliberately not guest-only: an invitation has to reach the invitee whether
// they are signed out, signed in as themselves, or signed in as someone else.
Route::get('invitation/{token}', [InvitationController::class, 'show'])
    ->name('invitation.accept');

Route::post('invitation', [InvitationController::class, 'store'])
    ->name('invitation.store');

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
