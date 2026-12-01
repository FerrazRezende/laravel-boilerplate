<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Models\User;
use Tests\TestCase;

class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sixth_attempt_is_locked_out_even_with_the_right_password(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $ignored) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => trans('auth.failed')]);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNotSame(trans('auth.failed'), session('errors')->first('email'));
    }

    public function test_the_lockout_is_per_email(): void
    {
        $locked = User::factory()->create();
        $other = User::factory()->create();

        foreach (range(1, 5) as $ignored) {
            $this->post('/login', ['email' => $locked->email, 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => $other->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($other);
    }

    public function test_a_successful_login_resets_the_counter(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 4) as $ignored) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/logout');

        foreach (range(1, 4) as $ignored) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => trans('auth.failed')]);
        }
    }
}
