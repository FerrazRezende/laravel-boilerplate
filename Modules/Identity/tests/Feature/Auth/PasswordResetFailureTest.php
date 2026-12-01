<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Feature\Auth;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Models\User;
use Tests\TestCase;

class PasswordResetFailureTest extends TestCase
{
    use RefreshDatabase;

    private function tokenFor(User $user): string
    {
        Notification::fake();
        $this->post('/forgot-password', ['email' => $user->email]);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        return $token;
    }

    private function reset(string $token, string $email, string $password = 'new-password-1', ?string $confirmation = null): TestResponse
    {
        return $this->post('/reset-password', [
            'token' => $token,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation ?? $password,
        ]);
    }

    public function test_an_invalid_token_does_not_change_the_password(): void
    {
        $user = User::factory()->create();
        $this->tokenFor($user);

        $this->reset('not-the-token', $user->email)->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_a_token_does_not_work_for_another_email(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $token = $this->tokenFor($user);

        $this->reset($token, $other->email)->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $other->fresh()->password));
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_a_token_can_only_be_used_once(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);

        $this->reset($token, $user->email)->assertSessionHasNoErrors();
        $this->reset($token, $user->email, 'another-password-2')->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('new-password-1', $user->fresh()->password));
    }

    public function test_a_mismatched_confirmation_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);

        $this->reset($token, $user->email, 'new-password-1', 'different')->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}
