<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Modules\FeatureFlags\Models\FeatureHistory;
use Modules\FeatureFlags\Models\FeatureSetting;
use Modules\FeatureFlags\Providers\FeatureFlagsServiceProvider;
use Modules\FeatureFlags\Services\FeatureFlagService;
use Modules\Identity\Models\User;
use Tests\TestCase;

class FeatureFlagTest extends TestCase
{
    use RefreshDatabase;

    private const FEATURE = 'demo-feature';

    protected function setUp(): void
    {
        parent::setUp();

        // The provider reads definitions at boot, which already happened, so
        // the test feature has to be declared and the provider re-booted.
        config()->set('features.definitions', [
            self::FEATURE => [
                'name' => 'Demo Feature',
                'description' => 'Exists only for this test.',
                'implemented_at' => null,
            ],
        ]);

        (new FeatureFlagsServiceProvider($this->app))->boot();

        Route::middleware(['web', 'auth', 'feature:'.self::FEATURE])
            ->get('/__feature-probe', fn () => response('reached'));
    }

    private function service(): FeatureFlagService
    {
        return app(FeatureFlagService::class);
    }

    public function test_route_is_reachable_while_the_feature_is_active(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->service()->activate(self::FEATURE, ['strategy' => 'all'], $user);

        $this->actingAs($user)->get('/__feature-probe')->assertOk();
    }

    public function test_route_is_refused_once_the_feature_is_deactivated(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->service()->deactivate(self::FEATURE, $user);

        $this->actingAs($user)->get('/__feature-probe')->assertNotFound();
    }

    public function test_admins_get_no_exemption_from_a_deactivated_feature(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->service()->deactivate(self::FEATURE, $admin);

        $this->actingAs($admin)->get('/__feature-probe')->assertNotFound();
    }

    public function test_a_visitor_only_sees_a_flag_that_is_on_for_everyone(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->service()->activate(self::FEATURE, ['strategy' => 'percentage', 'percentage' => 100], $admin);
        $this->assertFalse($this->service()->resolveForGuest(self::FEATURE));

        $this->service()->activate(self::FEATURE, ['strategy' => 'all'], $admin);
        $this->assertTrue($this->service()->resolveForGuest(self::FEATURE));

        $this->service()->deactivate(self::FEATURE, $admin);
        $this->assertFalse($this->service()->resolveForGuest(self::FEATURE));
    }

    public function test_editing_the_setting_row_directly_does_not_take_effect(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->service()->activate(self::FEATURE, ['strategy' => 'all'], $user);
        $this->actingAs($user)->get('/__feature-probe')->assertOk();

        FeatureSetting::where('feature_name', self::FEATURE)
            ->update(['is_active' => false, 'strategy' => 'inactive']);

        // Pennant caches the resolved value per scope, so the write above is
        // invisible until something purges it. This is why every change must go
        // through FeatureFlagService rather than touching the model.
        $this->actingAs($user)->get('/__feature-probe')->assertOk();

        Feature::purge(self::FEATURE);

        $this->actingAs($user)->get('/__feature-probe')->assertNotFound();
    }

    public function test_users_strategy_limits_the_feature_to_the_listed_users(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $allowed = User::factory()->create(['is_admin' => false]);
        $excluded = User::factory()->create(['is_admin' => false]);

        $this->service()->activate(
            self::FEATURE,
            ['strategy' => 'users', 'user_ids' => [(string) $allowed->id]],
            $admin,
        );

        $this->actingAs($allowed)->get('/__feature-probe')->assertOk();
        $this->actingAs($excluded)->get('/__feature-probe')->assertNotFound();
    }

    public function test_percentage_rollout_is_stable_for_the_same_user(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['is_admin' => false]);

        $this->service()->activate(
            self::FEATURE,
            ['strategy' => 'percentage', 'percentage' => 50],
            $admin,
        );

        $first = $this->service()->isActiveForUser(self::FEATURE, $user);

        // A user must not flip between requests, otherwise a rollout would show
        // and hide the feature at random for the same person.
        for ($i = 0; $i < 5; $i++) {
            Feature::purge(self::FEATURE);
            $this->assertSame($first, $this->service()->isActiveForUser(self::FEATURE, $user));
        }
    }

    public function test_zero_and_hundred_percent_are_absolute(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['is_admin' => false]);

        $this->service()->activate(self::FEATURE, ['strategy' => 'percentage', 'percentage' => 0], $admin);
        $this->assertFalse($this->service()->isActiveForUser(self::FEATURE, $user));

        $this->service()->activate(self::FEATURE, ['strategy' => 'percentage', 'percentage' => 100], $admin);
        $this->assertTrue($this->service()->isActiveForUser(self::FEATURE, $user));
    }

    public function test_active_features_reach_the_frontend_as_a_shared_prop(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->service()->activate(self::FEATURE, ['strategy' => 'all'], $user);

        // The whole UI gating story depends on this prop being present.
        $this->actingAs($user)
            ->get('/dashboard')
            ->assertInertia(fn ($page) => $page->where('activeFeatures', [self::FEATURE]));
    }

    public function test_switching_a_flag_back_on_keeps_its_percentage(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->service()->activate(self::FEATURE, ['strategy' => 'percentage', 'percentage' => 10], $admin);
        $this->service()->deactivate(self::FEATURE, $admin);

        $feature = $this->service()->getFeature(self::FEATURE);
        $this->assertSame('percentage', $feature['strategy']);
        $this->assertSame(10, $feature['percentage']);

        // This is what the list switch sends when it resumes the flag.
        $this->service()->activate(self::FEATURE, [
            'strategy' => $feature['strategy'],
            'percentage' => $feature['percentage'],
        ], $admin);

        $this->assertSame(10, $this->service()->getFeature(self::FEATURE)['percentage']);
    }

    public function test_activating_cannot_use_the_inactive_strategy(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->postJson('/system/features/'.self::FEATURE.'/activate', ['strategy' => 'inactive'])
            ->assertUnprocessable();
    }

    public function test_changing_strategy_clears_the_previous_strategy_fields(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();

        $this->service()->activate(self::FEATURE, ['strategy' => 'users', 'user_ids' => [(string) $user->id]], $admin);
        $this->service()->activate(self::FEATURE, ['strategy' => 'percentage', 'percentage' => 50], $admin);

        $setting = FeatureSetting::where('feature_name', self::FEATURE)->firstOrFail();
        $this->assertNull($setting->user_ids);

        $this->service()->activate(self::FEATURE, ['strategy' => 'all'], $admin);

        $setting->refresh();
        $this->assertSame(0, $setting->percentage);
        $this->assertNull($setting->user_ids);
    }

    public function test_the_percentage_salt_makes_each_flag_pick_a_different_slice(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        for ($i = 0; $i < 100; $i++) {
            User::factory()->create();
        }

        $users = User::orderBy('id')->get();

        $this->service()->activate(self::FEATURE, ['strategy' => 'percentage', 'percentage' => 50], $admin);
        $first = $this->service()->usersWithAccess(self::FEATURE, $users)->pluck('id')->all();

        config()->set('features.definitions.other-feature', [
            'name' => 'Other Feature',
            'description' => 'Exists only for this test.',
            'implemented_at' => null,
        ]);

        $this->service()->activate('other-feature', ['strategy' => 'percentage', 'percentage' => 50], $admin);
        $second = $this->service()->usersWithAccess('other-feature', $users)->pluck('id')->all();

        $this->assertNotSame($first, $second);
    }

    public function test_history_records_the_real_previous_state(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        // In testing every implemented flag is on by default, so deactivating
        // one that never had a setting is a real on -> off change.
        $this->service()->deactivate(self::FEATURE, $admin);

        $history = FeatureHistory::firstOrFail();
        $this->assertTrue($history->previous_state['is_active']);
        $this->assertFalse($history->new_state['is_active']);
    }

    public function test_an_unknown_flag_is_a_404_in_the_admin_api(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->postJson('/system/features/not.a.feature/activate', ['strategy' => 'all'])
            ->assertNotFound();
    }

    public function test_an_unknown_flag_is_a_404_in_the_public_api(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/features/not-a-feature')
            ->assertNotFound();
    }

    public function test_a_changed_environment_default_reaches_an_already_resolved_flag(): void
    {
        config()->set('app.env', 'production');
        config()->set('features.first_deploy_date', '2025-01-01');
        config()->set('features.definitions', [
            self::FEATURE => [
                'name' => 'Demo Feature',
                'description' => 'Exists only for this test.',
                'implemented_at' => '2026-01-01',
            ],
        ]);
        (new FeatureFlagsServiceProvider($this->app))->boot();

        $user = User::factory()->create();
        $this->assertFalse($this->service()->isActiveForUser(self::FEATURE, $user));

        config()->set('features.first_deploy_date', '2027-01-01');
        (new FeatureFlagsServiceProvider($this->app))->boot();

        $this->assertTrue($this->service()->isActiveForUser(self::FEATURE, $user));
    }
}
