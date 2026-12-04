<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Models\User;
use Tests\TestCase;

/**
 * The null broadcaster used in tests authorises everything, so this switches to
 * the real one and reloads the channel callbacks to prove the token route runs them.
 */
class BroadcastAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        require base_path('routes/channels.php');
    }

    private function authorizeChannel(string $channel, ?string $token): TestResponse
    {
        $request = $token === null ? $this : $this->withHeader('Authorization', "Bearer {$token}");

        return $request->postJson('/api/v1/broadcasting/auth', ['channel_name' => $channel, 'socket_id' => '1234.5678']);
    }

    public function test_a_token_authorises_a_private_channel(): void
    {
        $token = User::factory()->create()->createToken('Pixel 9')->plainTextToken;

        $this->authorizeChannel('private-presence', $token)->assertOk()->assertJsonStructure(['auth']);
    }

    public function test_a_user_only_gets_the_job_channel_of_their_own_id(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Pixel 9')->plainTextToken;

        $this->authorizeChannel("private-jobs.{$user->id}", $token)->assertOk();
        $this->authorizeChannel('private-jobs.someone-else', $token)->assertForbidden();
    }

    public function test_the_admin_channel_stays_closed_to_a_regular_user(): void
    {
        $token = User::factory()->create()->createToken('Pixel 9')->plainTextToken;

        $this->authorizeChannel('private-jobs-admin', $token)->assertForbidden();
    }

    public function test_without_a_token_it_is_unauthenticated(): void
    {
        $this->authorizeChannel('private-presence', null)->assertUnauthorized();
    }
}
