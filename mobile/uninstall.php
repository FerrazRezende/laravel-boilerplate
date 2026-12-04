<?php

/**
 * Undoes everything the mobile option wires into files outside mobile/.
 * Run by scripts/remove-feature.php (`php scripts/remove-feature.php mobile`),
 * which supplies replaceOrFail()/rmrf()/step() and deletes mobile/ afterwards.
 *
 * Slices and contributors are removed by convention, so a module that gains a
 * Modules/<Name>/mobile/ or Modules/<Name>/app/Mobile/ needs nothing here.
 * Everything else a module's mobile code touches belongs in this file.
 */

declare(strict_types=1);

step('apagando as fatias e os contributors dos módulos');

foreach (['Modules/*/mobile', 'Modules/*/app/Mobile'] as $pattern) {
    foreach (glob($pattern) ?: [] as $found) {
        rmrf($found);
    }
}

rmrf('app/Contracts');
rmrf('app/Http/Controllers/Api');
rmrf('tests/Feature/Api');

step('tirando a API de tokens do Identity');

rmrf('Modules/Identity/routes/api.php');
rmrf('Modules/Identity/app/Http/Controllers/Api');
rmrf('Modules/Identity/app/Http/Requests/ApiLoginRequest.php');
rmrf('Modules/Identity/app/Http/Requests/ApiRegisterRequest.php');
rmrf('Modules/Identity/database/migrations/2026_12_03_000001_create_personal_access_tokens_table.php');
rmrf('Modules/Identity/tests/Feature/Api');

replaceOrFail('Modules/Identity/app/Providers/RouteServiceProvider.php', <<<'PHP'


        // Declares its own middleware and prefix, like FeatureFlags' API routes.
        $this->loadRoutesFrom(module_path($this->name, '/routes/api.php'));
PHP);

replaceOrFail('Modules/Identity/app/Http/Requests/LoginRequest.php', "use Modules\\Identity\\Models\\User;\n");

replaceOrFail('Modules/Identity/app/Http/Requests/LoginRequest.php', <<<'PHP'

    /**
     * The same checks as authenticate(), for a caller that has no session to
     * sign into (the token API): it returns the user instead of logging them in.
     *
     * @throws ValidationException
     */
    public function authenticateWithoutSession(): User
    {
        $this->ensureIsNotRateLimited();

        $credentials = $this->only('email', 'password');
        $provider = Auth::guard('web')->getProvider();
        $user = $provider->retrieveByCredentials($credentials);

        if (! $user instanceof User || ! $provider->validateCredentials($user, $credentials) || ! $user->isActive()) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        return $user;
    }

PHP);

step('tirando os tokens do User');

replaceOrFail('Modules/Identity/app/Models/User.php', "use Laravel\\Sanctum\\HasApiTokens;\n");
replaceOrFail('Modules/Identity/app/Models/User.php', 'use HasApiTokens, HasFactory, HasKsuid,', 'use HasFactory, HasKsuid,');

replaceOrFail('Modules/Identity/app/Models/User.php', <<<'PHP'

    /**
     * A new password ends every other session of the account: whoever held a
     * token (a lost phone, say) must not keep access after a reset or change.
     */
    protected static function booted(): void
    {
        static::updated(function (self $user): void {
            if ($user->wasChanged('password')) {
                $user->tokens()->delete();
            }
        });
    }

PHP);

replaceOrFail('Modules/Identity/app/Models/User.php', <<<'PHP'
        return $this->withActiveAdminLock(function () use ($attributes): void {
            $this->update([...$attributes, 'active' => false]);
            $this->tokens()->delete();
        });
PHP, <<<'PHP'
        return $this->withActiveAdminLock(
            fn () => $this->update([...$attributes, 'active' => false]),
        );
PHP);

replaceOrFail('Modules/Identity/app/Models/User.php', <<<'PHP'
        return $this->withActiveAdminLock(function (): void {
            $this->tokens()->delete();
            $this->delete();
        });
PHP, <<<'PHP'
        return $this->withActiveAdminLock(fn () => $this->delete());
PHP);

step('tirando a API pública de features, que autentica por token');

rmrf('Modules/FeatureFlags/routes/api.php');
rmrf('Modules/FeatureFlags/app/Http/Controllers/Api');

replaceOrFail('Modules/FeatureFlags/app/Providers/RouteServiceProvider.php', "        \$this->mapApiRoutes();\n");

replaceOrFail('Modules/FeatureFlags/app/Providers/RouteServiceProvider.php', <<<'PHP'

    protected function mapApiRoutes(): void
    {
        $this->loadRoutesFrom(module_path($this->name, '/routes/api.php'));
    }

PHP);

replaceOrFail('Modules/FeatureFlags/tests/Feature/FeatureFlagTest.php', <<<'PHP'

    public function test_an_unknown_flag_is_a_404_in_the_public_api(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/features/not-a-feature')
            ->assertNotFound();
    }

PHP);

replaceOrFail('Modules/FeatureFlags/tests/Feature/FeatureAdminEndpointsTest.php', <<<'PHP'

    public function test_the_public_api_needs_a_token_and_reports_the_flag_for_that_user(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();
        $this->service()->activate(self::FEATURE, ['strategy' => 'users', 'user_ids' => [$user->id]], $admin);
        $other = User::factory()->create();

        $this->getJson('/api/v1/features')->assertUnauthorized();
        $this->getJson('/api/v1/features/'.self::FEATURE)->assertUnauthorized();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/features/'.self::FEATURE)
            ->assertOk()
            ->assertExactJson(['feature' => self::FEATURE, 'is_active' => true]);

        $this->actingAs($other, 'sanctum')
            ->getJson('/api/v1/features/'.self::FEATURE)
            ->assertOk()
            ->assertExactJson(['feature' => self::FEATURE, 'is_active' => false]);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/features')
            ->assertOk()
            ->assertJsonFragment([self::FEATURE]);
        $this->actingAs($other, 'sanctum')->getJson('/api/v1/features')
            ->assertOk()
            ->assertJsonMissing([self::FEATURE]);
    }

PHP);

step('desfazendo a fiação do snapshot de sessão nos providers');

foreach ([
    'Identity' => ['Modules/Identity/app/Providers/IdentityServiceProvider.php', 'Modules\Identity\Mobile\UserContributor', 'UserContributor'],
    'Permissions' => ['Modules/Permissions/app/Providers/PermissionsServiceProvider.php', 'Modules\Permissions\Mobile\PermissionsContributor', 'PermissionsContributor'],
    'FeatureFlags' => ['Modules/FeatureFlags/app/Providers/FeatureFlagsServiceProvider.php', 'Modules\FeatureFlags\Mobile\FeaturesContributor', 'FeaturesContributor'],
    'Presence' => ['Modules/Presence/app/Providers/PresenceServiceProvider.php', 'Modules\Presence\Mobile\StatusContributor', 'StatusContributor'],
] as [$provider, $contributor, $class]) {
    replaceOrFail($provider, "use App\\Contracts\\MobileSessionContributor;\n");
    replaceOrFail($provider, "use {$contributor};\n");
    replaceOrFail($provider, "\n    public function register(): void\n    {\n        parent::register();\n\n        \$this->app->tag({$class}::class, MobileSessionContributor::class);\n    }\n");
}

replaceOrFail('app/Providers/AppServiceProvider.php', "use App\\Contracts\\MobileSessionContributor;\nuse App\\Http\\Controllers\\Api\\V1\\MeController;\n");
replaceOrFail('app/Providers/AppServiceProvider.php', <<<'PHP'
        $this->app->when(MeController::class)
            ->needs('$contributors')
            ->giveTagged(MobileSessionContributor::class);
PHP, '        //');

step('tirando a escrita offline do Presence e a tela de dispositivos do Profile');

rmrf('Modules/Presence/routes/api.php');
rmrf('Modules/Presence/tests/Feature/Api');
rmrf('app/Http/Middleware/EnsureIdempotency.php');
rmrf('Modules/Profile/app/Http/Controllers/ProfileDevicesController.php');
rmrf('Modules/Profile/resources/assets/js/Pages/Profile/Partials/DevicesForm.vue');

replaceOrFail('Modules/Presence/app/Providers/RouteServiceProvider.php', <<<'PHP'


        // Declares its own middleware and prefix, like the other modules' API routes.
        $this->loadRoutesFrom(module_path($this->name, '/routes/api.php'));
PHP);

replaceOrFail('bootstrap/app.php', "use App\\Http\\Middleware\\EnsureIdempotency;\n");
replaceOrFail('bootstrap/app.php', "            'idempotent' => EnsureIdempotency::class,\n");

replaceOrFail('Modules/Profile/routes/web.php', "use Modules\\Profile\\Http\\Controllers\\ProfileDevicesController;\n");
replaceOrFail('Modules/Profile/routes/web.php', <<<'PHP'
    Route::delete('/profile/devices', [ProfileDevicesController::class, 'destroyAll'])
        ->name('profile.devices.destroy-all');
    Route::delete('/profile/devices/{token}', [ProfileDevicesController::class, 'destroy'])
        ->whereNumber('token')
        ->name('profile.devices.destroy');

PHP);

replaceOrFail('Modules/Profile/app/Http/Controllers/ProfileInformationController.php', <<<'PHP'
        return Inertia::render('Profile/Edit', [
            'devices' => $request->user()->tokens()->latest('id')->get()->map(fn ($token) => [
                'id' => $token->id,
                'name' => $token->name,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
            ])->all(),
        ]);
PHP, "        return Inertia::render('Profile/Edit');");

replaceOrFail('Modules/Profile/resources/assets/js/Pages/Profile/Edit.vue', "import DevicesForm from './Partials/DevicesForm.vue';\n");
replaceOrFail('Modules/Profile/resources/assets/js/Pages/Profile/Edit.vue', <<<'VUE'
                <div
                    class="bg-card shadow-sm rounded-lg border border-border p-4 sm:p-8"
                >
                    <DevicesForm class="max-w-xl" />
                </div>


VUE);

step('tirando o Sanctum, o CORS e o JSON forçado da API');

rmrf('config/sanctum.php');
rmrf('config/cors.php');

replaceOrFail('.env.example', <<<'ENV'
# Minutes a mobile API token stays valid (30 days).
SANCTUM_EXPIRATION=43200
# Origins allowed to call /api/v1 from a packaged app, comma separated (defaults to Tauri's webview origins).
CORS_ALLOWED_ORIGINS=tauri://localhost,http://tauri.localhost,https://tauri.localhost


ENV);

replaceOrFail('routes/console.php', "Schedule::command('sanctum:prune-expired', ['--hours' => 24])->daily();\n");

replaceOrFail('bootstrap/app.php', <<<'PHP'
        // A client that forgets `Accept: application/json` would otherwise get a
        // redirect to the login page instead of a 401, or an HTML 404.
        $exceptions->shouldRenderJsonWhen(
            fn ($request, Throwable $exception) => $request->is('api/*') || $request->expectsJson(),
        );
PHP, '        //');

step('tirando as traduções do mobile');

replaceOrFail('Modules/Identity/lang/en.json', ",\n    \"Signed out.\": \"Signed out.\",\n    \"Don't have an account?\": \"Don't have an account?\",\n    \"Showing the last saved data.\": \"Showing the last saved data.\"");
replaceOrFail('Modules/Identity/lang/pt.json', ",\n    \"Signed out.\": \"Sessão encerrada.\",\n    \"Don't have an account?\": \"Não tem uma conta?\",\n    \"Showing the last saved data.\": \"Mostrando os últimos dados salvos.\"");
replaceOrFail('Modules/Identity/lang/es.json', ",\n    \"Signed out.\": \"Sesión cerrada.\",\n    \"Don't have an account?\": \"¿No tienes una cuenta?\",\n    \"Showing the last saved data.\": \"Mostrando los últimos datos guardados.\"");

replaceOrFail('Modules/Profile/lang/en.json', ",\n    \"Connected devices\": \"Connected devices\",\n    \"Apps signed in to your account with an access token. Revoke the ones you no longer use.\": \"Apps signed in to your account with an access token. Revoke the ones you no longer use.\",\n    \"No connected devices.\": \"No connected devices.\",\n    \"Never used\": \"Never used\",\n    \"Last used :date\": \"Last used :date\",\n    \"Revoke\": \"Revoke\",\n    \"Revoke all\": \"Revoke all\"");
replaceOrFail('Modules/Profile/lang/pt.json', ",\n    \"Connected devices\": \"Dispositivos conectados\",\n    \"Apps signed in to your account with an access token. Revoke the ones you no longer use.\": \"Apps conectados à sua conta com um token de acesso. Revogue os que você não usa mais.\",\n    \"No connected devices.\": \"Nenhum dispositivo conectado.\",\n    \"Never used\": \"Nunca usado\",\n    \"Last used :date\": \"Último uso :date\",\n    \"Revoke\": \"Revogar\",\n    \"Revoke all\": \"Revogar todos\"");
replaceOrFail('Modules/Profile/lang/es.json', ",\n    \"Connected devices\": \"Dispositivos conectados\",\n    \"Apps signed in to your account with an access token. Revoke the ones you no longer use.\": \"Apps conectadas a tu cuenta con un token de acceso. Revoca las que ya no uses.\",\n    \"No connected devices.\": \"No hay dispositivos conectados.\",\n    \"Never used\": \"Nunca usado\",\n    \"Last used :date\": \"Último uso :date\",\n    \"Revoke\": \"Revocar\",\n    \"Revoke all\": \"Revocar todos\"");

step('tirando as seções do mobile do AGENTS.md');

$agents = file_get_contents('AGENTS.md');
$from = strpos($agents, '## API tokens (`/api/v1`)');
$until = strpos($agents, '## Seeders');

if ($from === false || $until === false || $until < $from) {
    fail('não achei no AGENTS.md as seções "API tokens" e "Seeders" que delimitam o trecho do mobile.');
}

replaceOrFail('AGENTS.md', substr($agents, $from, $until - $from));
