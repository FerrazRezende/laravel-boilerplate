<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Feature;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Tests\TestCase;

class EmailNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_accepts_a_different_case_from_the_stored_address(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->post('/login', [
            'email' => 'Ana@Example.com',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_registration_stores_the_address_in_lowercase(): void
    {
        $this->post('/register', [
            'name' => 'Ana',
            'email' => 'Ana@Example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertSame('ana@example.com', User::where('name', 'Ana')->firstOrFail()->email);
    }

    public function test_registration_rejects_an_address_that_only_differs_by_case(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        $this->post('/register', [
            'name' => 'Other Ana',
            'email' => 'ANA@Example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('email');
    }

    public function test_a_user_created_with_mixed_case_can_save_their_profile(): void
    {
        $user = User::factory()->create(['email' => 'Bob@Corp.com']);

        $this->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => 'Bob@Corp.com',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertSame('bob@corp.com', $user->fresh()->email);
    }

    public function test_the_admin_create_path_stores_the_address_in_lowercase(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->post('/system/users', [
                'name' => 'Carol',
                'email' => 'Carol@Example.com',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('carol@example.com', User::where('name', 'Carol')->firstOrFail()->email);
    }

    public function test_forgot_password_matches_regardless_of_case(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->post('/forgot-password', ['email' => 'ANA@EXAMPLE.COM']);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_password_reset_matches_regardless_of_case(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->post('/forgot-password', ['email' => 'ana@example.com']);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => 'ANA@EXAMPLE.COM',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])->assertSessionHasNoErrors();

            return true;
        });
    }

    public function test_the_database_rejects_two_accounts_that_differ_only_by_case(): void
    {
        User::factory()->create(['email' => 'dup@example.com']);
        $other = User::factory()->create();

        $this->expectException(QueryException::class);

        // Raw write bypasses the model mutator, so this reaches the index.
        DB::table('users')->where('id', $other->id)->update(['email' => 'DUP@example.com']);
    }
}
