<?php

declare(strict_types=1);

namespace Modules\Presence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Modules\Identity\Models\User;
use Tests\TestCase;

/**
 * Runs the callbacks registered in routes/channels.php, because the null
 * broadcaster used in tests never consults them over HTTP.
 */
class PresenceChannelAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function authorize(string $channel, User $user): mixed
    {
        $callback = Broadcast::driver()->getChannels()->get($channel);

        $this->assertNotNull($callback, "canal {$channel} não registrado");

        return $callback($user);
    }

    public function test_the_status_channel_lets_any_user_in_and_identifies_them(): void
    {
        $user = User::factory()->create();

        $this->assertSame(['id' => $user->id, 'name' => $user->name], $this->authorize('presence', $user));
    }

    public function test_the_online_channel_identifies_members_with_a_string_id(): void
    {
        $user = User::factory()->create();

        $this->assertSame(['id' => (string) $user->id, 'name' => $user->name], $this->authorize('online-users', $user));
    }
}
