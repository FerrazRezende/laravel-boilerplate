<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Providers;

use App\Contracts\MobileSessionContributor;
use Illuminate\Support\Facades\Schema;
use Laravel\Pennant\Feature;
use Modules\FeatureFlags\Listeners\ForgetDeletedUserFeatures;
use Modules\FeatureFlags\Mobile\FeaturesContributor;
use Modules\FeatureFlags\Models\FeatureSetting;
use Modules\FeatureFlags\Services\FeatureFlagService;
use Modules\Identity\Models\User;
use Nwidart\Modules\Support\ModuleServiceProvider;

class FeatureFlagsServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'FeatureFlags';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'featureflags';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // The base ModuleServiceProvider merges config/config.php under the
        // 'featureflags' key; also merge it under 'features' so every
        // pre-existing config('features.xxx') call site keeps working.
        $this->mergeConfigFrom(module_path($this->name, 'config/config.php'), 'features');

        $definitions = config('features.definitions', []);

        foreach ($definitions as $featureName => $definition) {
            Feature::define($featureName, function (User $user) use ($featureName) {
                return $this->app->make(FeatureFlagService::class)->resolve($featureName, $user);
            });
        }

        $this->purgeCachedDefaults($definitions);

        User::deleted(fn (User $user) => $this->app->make(ForgetDeletedUserFeatures::class)->handle($user));
    }

    public function register(): void
    {
        parent::register();

        $this->app->tag(FeaturesContributor::class, MobileSessionContributor::class);
    }

    /**
     * A flag with no setting row is decided by the environment default. Pennant
     * caches that answer, so a changed FIRST_DEPLOY_DATE or implemented_at would
     * otherwise keep the value resolved under the old configuration.
     */
    private function purgeCachedDefaults(array $definitions): void
    {
        try {
            if (! Schema::hasTable('feature_settings') || ! Schema::hasTable('features')) {
                return;
            }

            $configured = FeatureSetting::query()->pluck('feature_name')->all();
            $defaultsOnly = array_values(array_diff(array_keys($definitions), $configured));

            if ($defaultsOnly !== []) {
                Feature::purge($defaultsOnly);
            }
        } catch (\Throwable) {
            // Boot (including `artisan test`) can happen before the database is
            // reachable or migrated. Purging is only a refresh; the next boot
            // with a live database does it.
        }
    }
}
