<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Models\User;
use Tests\TestCase;

class TokenManagementTest extends TestCase
{
    use RefreshDatabase;

    private function bearer(string $token): self
    {
        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_it_lists_only_the_own_devices_and_marks_the_current_one(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $phone = $user->createToken('Pixel 9');
        $user->createToken('iPad');
        $other->createToken('Not mine');

        $response = $this->bearer($phone->plainTextToken)->getJson('/api/v1/tokens')->assertOk();

        $response->assertJsonCount(2, 'data');
        $this->assertEqualsCanonicalizing(['iPad', 'Pixel 9'], collect($response->json('data'))->pluck('name')->all());
        $this->assertSame(['Pixel 9'], collect($response->json('data'))->where('current', true)->pluck('name')->all());
    }

    public function test_it_revokes_one_device_and_that_token_stops_working_at_once(): void
    {
        $user = User::factory()->create();
        $phone = $user->createToken('Pixel 9');
        $ipad = $user->createToken('iPad');

        $this->bearer($phone->plainTextToken)->deleteJson('/api/v1/tokens/'.$ipad->accessToken->id)->assertNoContent();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $ipad->accessToken->id]);
        $this->app['auth']->forgetGuards();
        $this->bearer($ipad->plainTextToken)->getJson('/api/v1/tokens')->assertUnauthorized();
    }

    public function test_another_users_token_is_a_404_and_stays_alive(): void
    {
        $user = User::factory()->create();
        $theirs = User::factory()->create()->createToken('Theirs');

        $this->bearer($user->createToken('Mine')->plainTextToken)
            ->deleteJson('/api/v1/tokens/'.$theirs->accessToken->id)
            ->assertNotFound();

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $theirs->accessToken->id]);
    }

    public function test_signing_out_of_the_other_devices_keeps_the_current_one(): void
    {
        $user = User::factory()->create();
        $current = $user->createToken('Pixel 9');
        $user->createToken('iPad');
        $user->createToken('Laptop');

        $this->bearer($current->plainTextToken)->deleteJson('/api/v1/tokens')->assertNoContent();

        $this->assertSame([$current->accessToken->id], $user->tokens()->pluck('id')->all());
    }

    public function test_a_login_past_the_limit_drops_the_oldest_tokens(): void
    {
        $user = User::factory()->create();
        $first = $user->createToken('Oldest');

        foreach (range(1, 9) as $number) {
            $user->createToken("Device {$number}");
        }

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'New'])->assertOk();

        $this->assertSame(10, $user->tokens()->count());
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $first->accessToken->id]);
        $this->assertTrue($user->tokens()->where('name', 'New')->exists());
    }
}
