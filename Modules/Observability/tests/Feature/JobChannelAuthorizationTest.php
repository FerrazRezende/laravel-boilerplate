<?php

declare(strict_types=1);

namespace Modules\Observability\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Modules\Identity\Models\User;
use Tests\TestCase;

/**
 * The null broadcaster authorizes every channel over HTTP, so these call the
 * callbacks registered in routes/channels.php directly.
 */
class JobChannelAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function authorize(string $pattern, User $user, string ...$parameters): mixed
    {
        $callback = Broadcast::driver()->getChannels()->get($pattern);

        $this->assertNotNull($callback, "canal {$pattern} não registrado");

        return $callback($user, ...$parameters);
    }

    public function test_only_admins_join_the_operator_channel(): void
    {
        $this->assertTrue($this->authorize('jobs-admin', User::factory()->create(['is_admin' => true])));
        $this->assertFalse($this->authorize('jobs-admin', User::factory()->create(['is_admin' => false])));
    }

    public function test_a_user_only_joins_their_own_jobs_channel(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->assertTrue($this->authorize('jobs.{id}', $user, $user->id));
        $this->assertFalse($this->authorize('jobs.{id}', $user, $other->id));
    }

    public function test_an_admin_does_not_get_other_users_private_jobs_channel(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();

        $this->assertFalse($this->authorize('jobs.{id}', $admin, $user->id));
    }
}
