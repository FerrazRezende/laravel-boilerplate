<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Permissions\Http\Controllers\ImpersonateController;
use Modules\Permissions\Http\Controllers\PermissionController;
use Modules\Permissions\Http\Controllers\RoleController;
use Modules\Permissions\Http\Controllers\UserController;

/*
|--------------------------------------------------------------------------
| System Routes
|--------------------------------------------------------------------------
|
| Routes for the system administration panel (/system/*).
| Each action is authorised by a Policy (the Policies of this module and of Identity):
| admins pass, everyone else needs the matching permission, and a denial is a
| 404. Impersonation stays behind the `admin` middleware.
| Permissions, Roles, Users, Impersonate. Features live in the FeatureFlags
| module's own routes file.
|
*/

Route::middleware(['web', 'auth'])
    ->prefix('system')
    ->name('system.')
    ->group(function (): void {
        // Permissions screen (read-only)
        Route::get('/permissions', [PermissionController::class, 'index'])->name('permissions.index');

        // Roles
        Route::get('/roles/create', [RoleController::class, 'create'])->name('roles.create');
        Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
        Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
        Route::post('/roles/{role}/permissions', [RoleController::class, 'syncPermissions'])->name('roles.permissions.sync');

        // Users
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::put('/users/{user}/role', [UserController::class, 'updateRole'])->name('users.role.update');
        Route::post('/users/{user}/permissions', [UserController::class, 'syncPermissions'])->name('users.permissions.sync');
        Route::get('/users/{user}/activities', [UserController::class, 'activities'])->name('users.activities');
        Route::post('/users/{user}/invitation', [UserController::class, 'resendInvitation'])->name('users.invitation');
        Route::post('/users/{user}/impersonate', [ImpersonateController::class, 'start'])->middleware('admin')->name('users.impersonate.start');
    });

// Outside the admin group: while impersonating, the signed-in user is the
// non-admin being impersonated, and they are the one who has to stop.
Route::middleware(['web', 'auth'])
    ->post('/system/stop-impersonating', [ImpersonateController::class, 'stop'])
    ->name('system.impersonate.stop');
