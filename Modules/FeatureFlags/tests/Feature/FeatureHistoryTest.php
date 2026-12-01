<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Modules\FeatureFlags\Models\FeatureHistory;
use Modules\FeatureFlags\Models\FeatureSetting;
use Modules\FeatureFlags\Providers\FeatureFlagsServiceProvider;
use Modules\FeatureFlags\Services\FeatureFlagService;
use Modules\Identity\Models\User;
use Tests\TestCase;

class FeatureHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function defineFeature(string $feature): void
    {
        config()->set("features.definitions.{$feature}", [
            'name' => 'History probe',
            'description' => 'Exists only for this test.',
            'implemented_at' => null,
        ]);
        (new FeatureFlagsServiceProvider($this->app))->boot();
    }

    public function test_deleting_an_admin_keeps_the_changes_they_made(): void
    {
        $feature = 'history-probe';
        $this->defineFeature($feature);

        $admin = User::factory()->create(['is_admin' => true]);
        $service = app(FeatureFlagService::class);
        $service->activate($feature, ['strategy' => 'all'], $admin);

        $admin->delete();

        $history = $service->getHistory($feature)->first();

        $this->assertSame(1, FeatureHistory::count());
        $this->assertNotNull(FeatureHistory::first()->actor_id);
        $this->assertSame($admin->name, $history['actor']);
        $this->assertFalse($history['actor_active']);
    }

    public function test_deleting_a_user_clears_their_flags_and_allowlist_seat(): void
    {
        $feature = 'cleanup-probe';
        $this->defineFeature($feature);

        $actor = User::factory()->create(['is_admin' => true]);
        $target = User::factory()->create();
        $service = app(FeatureFlagService::class);
        $service->activate($feature, [
            'strategy' => 'users',
            'user_ids' => [$target->id],
        ], $actor);

        Feature::for($target)->active($feature);
        $this->assertGreaterThan(0, DB::table('features')->count());

        $historyBefore = FeatureHistory::count();

        $target->delete();

        $this->assertNull(FeatureSetting::where('feature_name', $feature)->firstOrFail()->user_ids);
        $this->assertSame(0, DB::table('features')->count());
        $this->assertSame($historyBefore, FeatureHistory::count());
    }
}
