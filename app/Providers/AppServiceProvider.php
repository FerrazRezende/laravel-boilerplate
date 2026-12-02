<?php

namespace App\Providers;

use App\Contracts\MobileSessionContributor;
use App\Http\Controllers\Api\V1\MeController;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Modules\Permissions\Policies\RolePolicy;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->when(MeController::class)
            ->needs('$contributors')
            ->giveTagged(MobileSessionContributor::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Admins pass every Policy. This only covers RBAC: feature flags are not
        // Gate checks, so an admin gets no exemption from them.
        Gate::before(fn ($user) => $user->is_admin === true ? true : null);

        // Role is Spatie's class, so Laravel cannot discover its policy beside the
        // model the way it does for ours. Registered here because the module
        // providers do not survive the flat (--mvc) layout and this file does.
        Gate::policy(Role::class, RolePolicy::class);
    }
}
