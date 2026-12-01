<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Modules\Presence\Models\UserActivity;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// model:prune only discovers models under app/Models, so a model that lives
// elsewhere is listed by hand. Runs in the `scheduler` Compose service.
Schedule::command('model:prune', ['--model' => [UserActivity::class]])->daily();

Schedule::command('queue:prune-failed', ['--hours' => 168])->daily();
Schedule::command('auth:clear-resets')->daily();
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->daily();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
