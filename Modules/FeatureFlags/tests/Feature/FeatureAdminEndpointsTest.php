<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\FeatureFlags\Enums\FeatureHistoryActionEnum;
use Modules\FeatureFlags\Models\FeatureHistory;
use Modules\FeatureFlags\Providers\FeatureFlagsServiceProvider;
use Modules\FeatureFlags\Services\FeatureFlagService;
use Modules\Identity\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FeatureAdminEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private const FEATURE = 'endpoint-probe';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('features.definitions', [
            self::FEATURE => [
                'name' => 'Endpoint probe',
                'description' => 'Exists only for this test.',
                'implemented_at' => null,
            ],
        ]);
        (new FeatureFlagsServiceProvider($this->app))->boot();
    }

    private function service(): FeatureFlagService
    {
        return app(FeatureFlagService::class);
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $role = Role::create(['name' => 'Delegate '.uniqid(), 'guard_name' => 'web']);
        $role->syncPermissions($permissions);
        $user->assignRole($role);

        return $user;
    }

    /**
     * Sorted, because rows written in the same second have no reliable order.
     *
     * @param  array<int, FeatureHistoryActionEnum>  $expected
     */
    private function assertHistoryActions(array $expected): void
    {
        $actual = FeatureHistory::all()->map(fn (FeatureHistory $history) => $history->action->value)->sort()->values()->all();
        $wanted = collect($expected)->map(fn (FeatureHistoryActionEnum $action) => $action->value)->sort()->values()->all();

        $this->assertSame($wanted, $actual);
    }

    public function test_every_write_endpoint_answers_404_without_features_edit_and_works_with_it(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $target = User::factory()->create();
        $this->service()->activate(self::FEATURE, ['strategy' => 'users', 'user_ids' => []], $admin);
        $base = '/system/features/'.self::FEATURE;

        $writes = [
            ['post', "{$base}/activate", ['strategy' => 'all']],
            ['post', "{$base}/deactivate", []],
            ['patch', $base, ['percentage' => 10]],
            ['post', "{$base}/users", ['user_id' => $target->id]],
            ['delete', "{$base}/users/{$target->id}", []],
        ];

        $viewer = $this->userWith('features.view');
        foreach ($writes as [$method, $uri, $body]) {
            $this->actingAs($viewer)->json($method, $uri, $body)->assertNotFound("{$method} {$uri} as viewer");
        }
        $this->assertCount(1, FeatureHistory::all());

        $editor = $this->userWith('features.edit');
        foreach ($writes as [$method, $uri, $body]) {
            $this->actingAs($editor)->json($method, $uri, $body)->assertOk("{$method} {$uri} as editor");
        }
    }

    public function test_reading_needs_features_view(): void
    {
        $nobody = $this->userWith();
        $viewer = $this->userWith('features.view');

        foreach (['', '/history'] as $suffix) {
            $uri = '/system/features/'.self::FEATURE.$suffix;
            $this->actingAs($nobody)->getJson($uri)->assertNotFound();
            $this->actingAs($viewer)->getJson($uri)->assertOk();
        }
    }

    public function test_deactivating_through_the_endpoint_records_history_and_purges_the_cached_answer(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();
        $this->service()->activate(self::FEATURE, ['strategy' => 'all'], $admin);

        $this->assertTrue($this->service()->isActiveForUser(self::FEATURE, $user));

        $this->actingAs($admin)->postJson('/system/features/'.self::FEATURE.'/deactivate')->assertOk();

        $this->assertFalse($this->service()->isActiveForUser(self::FEATURE, $user));
        $this->assertHistoryActions([FeatureHistoryActionEnum::ACTIVATED, FeatureHistoryActionEnum::DEACTIVATED]);
    }

    public function test_updating_the_percentage_records_both_values_and_purges_the_cached_answer(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();
        $this->service()->activate(self::FEATURE, ['strategy' => 'percentage', 'percentage' => 0], $admin);

        $this->assertFalse($this->service()->isActiveForUser(self::FEATURE, $user));

        $this->actingAs($admin)
            ->patchJson('/system/features/'.self::FEATURE, ['percentage' => 100])
            ->assertOk();

        $this->assertTrue($this->service()->isActiveForUser(self::FEATURE, $user));

        $update = FeatureHistory::where('action', FeatureHistoryActionEnum::UPDATED)->firstOrFail();
        $this->assertSame(0, $update->previous_state['percentage']);
        $this->assertSame(100, $update->new_state['percentage']);
        $this->assertSame($admin->id, $update->actor_id);
    }

    public function test_adding_and_removing_a_user_changes_access_and_leaves_history(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $listed = User::factory()->create();
        $this->service()->activate(self::FEATURE, ['strategy' => 'users', 'user_ids' => [$admin->id]], $admin);

        $this->assertFalse($this->service()->isActiveForUser(self::FEATURE, $listed));

        $this->actingAs($admin)
            ->postJson('/system/features/'.self::FEATURE.'/users', ['user_id' => $listed->id])
            ->assertOk();
        $this->assertTrue($this->service()->isActiveForUser(self::FEATURE, $listed));

        $this->actingAs($admin)
            ->deleteJson('/system/features/'.self::FEATURE."/users/{$listed->id}")
            ->assertOk();
        $this->assertFalse($this->service()->isActiveForUser(self::FEATURE, $listed));

        $this->assertHistoryActions([
            FeatureHistoryActionEnum::ACTIVATED,
            FeatureHistoryActionEnum::UPDATED,
            FeatureHistoryActionEnum::UPDATED,
        ]);
    }

    public function test_adding_a_user_who_does_not_exist_is_rejected_without_history(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->service()->activate(self::FEATURE, ['strategy' => 'users', 'user_ids' => []], $admin);

        $this->actingAs($admin)
            ->postJson('/system/features/'.self::FEATURE.'/users', ['user_id' => 'missing'])
            ->assertUnprocessable();

        $this->assertCount(1, FeatureHistory::all());
    }

    public function test_percentage_rollout_selects_exactly_the_users_the_hash_picks(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $users = User::factory()->count(12)->create();
        $this->service()->activate(self::FEATURE, ['strategy' => 'percentage', 'percentage' => 40], $admin);

        foreach ($users as $user) {
            $expected = (crc32(self::FEATURE.'|'.$user->id) % 100) < 40;

            $this->assertSame($expected, $this->service()->isActiveForUser(self::FEATURE, $user), "user {$user->id}");
        }
    }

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
}
