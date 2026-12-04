<?php

namespace Modules\Presence\Providers;

use App\Contracts\MobileSessionContributor;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Presence\Mobile\StatusContributor;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PresenceServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Presence';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'presence';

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

        $this->app->tag(StatusContributor::class, MobileSessionContributor::class);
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
