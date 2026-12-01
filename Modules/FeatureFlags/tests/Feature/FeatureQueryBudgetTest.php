<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Tests\TestCase;

class FeatureQueryBudgetTest extends TestCase
{
    use RefreshDatabase;

    private function countQueries(callable $request): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $request();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_the_flags_screen_query_count_does_not_grow_with_users(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        User::factory()->count(5)->create();

        // Warm Pennant's cache so the second measurement only reflects the
        // page's own queries.
        $this->actingAs($admin)->get('/system/features/ai')->assertOk();

        $few = $this->countQueries(fn () => $this->actingAs($admin)->get('/system/features/ai')->assertOk());

        User::factory()->count(20)->create();

        $many = $this->countQueries(fn () => $this->actingAs($admin)->get('/system/features/ai')->assertOk());

        $this->assertLessThanOrEqual($few + 3, $many);
        $this->assertLessThan(30, $many);
    }

    public function test_the_users_screen_query_count_does_not_grow_with_users(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        User::factory()->count(5)->create();

        $few = $this->countQueries(fn () => $this->actingAs($admin)->get('/system/users')->assertOk());

        User::factory()->count(20)->create();

        $many = $this->countQueries(fn () => $this->actingAs($admin)->get('/system/users')->assertOk());

        $this->assertLessThanOrEqual($few + 3, $many);
    }

    public function test_an_allowlist_id_must_name_a_real_user(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->postJson('/system/features/ai/activate', [
                'strategy' => 'users',
                'user_ids' => ['does-not-exist'],
            ])
            ->assertUnprocessable();

        $this->assertDatabaseMissing('feature_settings', ['feature_name' => 'ai']);
    }
}
