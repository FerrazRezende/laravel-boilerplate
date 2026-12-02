<?php

namespace Modules\Permissions\Providers;

use App\Contracts\MobileSessionContributor;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Permissions\Mobile\PermissionsContributor;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PermissionsServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Permissions';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'permissions';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->tag(PermissionsContributor::class, MobileSessionContributor::class);
    }

    /**
     * Define module schedules.
     *
     * @param  $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }
}
