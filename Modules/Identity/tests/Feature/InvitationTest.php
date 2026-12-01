<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\UserInvitation;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_user_sends_a_queued_invitation(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post('/system/users', [
            'name' => 'Invitee',
            'email' => 'invitee@example.com',
        ])->assertSessionHasNoErrors();

        $invitee = User::where('email', 'invitee@example.com')->firstOrFail();

        Notification::assertSentTo($invitee, UserInvitation::class);
    }

    public function test_invitations_keep_their_own_expiry(): void
    {
        $this->assertGreaterThan(
            config('auth.passwords.users.expire'),
            config('auth.passwords.invitations.expire'),
        );
    }

    public function test_a_guest_can_accept_an_invitation(): void
    {
        $user = User::factory()->create(['password_changed_at' => null]);
        $token = Password::broker('invitations')->createToken($user);

        $this->get(route('invitation.accept', ['token' => $token, 'email' => $user->email]))
            ->assertOk();

        $this->post(route('invitation.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('login'));

        $this->assertNotNull($user->fresh()->password_changed_at);
    }

    public function test_an_admin_signed_in_as_someone_else_is_told_instead_of_silently_redirected(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $invitee = User::factory()->create();
        $token = Password::broker('invitations')->createToken($invitee);

        $this->actingAs($admin)
            ->get(route('invitation.accept', ['token' => $token, 'email' => $invitee->email]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('message');
    }

    public function test_the_invitee_may_accept_while_signed_in(): void
    {
        $invitee = User::factory()->create();
        $token = Password::broker('invitations')->createToken($invitee);

        $this->actingAs($invitee)
            ->get(route('invitation.accept', ['token' => $token, 'email' => $invitee->email]))
            ->assertOk();
    }

    public function test_an_admin_can_get_a_fresh_link_without_sending_mail(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();

        $response = $this->actingAs($admin)
            ->postJson("/system/users/{$user->id}/invitation", ['send' => false])
            ->assertOk()
            ->assertJsonStructure(['url']);

        $this->assertStringContainsString('/invitation/', $response->json('url'));
    }
}
