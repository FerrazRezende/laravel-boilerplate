<?php

namespace Modules\Profile\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Identity\Models\User;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_avatar_url_changes_when_the_photo_changes(): void
    {
        $user = User::factory()->create(['avatar' => 'avatars/first.png']);
        $first = $user->avatar;

        $user->update(['avatar' => 'avatars/second.png']);

        $this->assertNotSame($first, $user->fresh()->avatar);
        $this->assertStringContainsString('?v=', $first);
    }

    public function test_uploading_a_new_photo_removes_the_old_file(): void
    {
        Storage::fake('rustfs');
        Storage::disk('rustfs')->put('avatars/old.png', 'png');

        $user = User::factory()->create(['avatar' => 'avatars/old.png']);

        $this->actingAs($user)
            ->post('/profile/photo', ['photo' => UploadedFile::fake()->image('new.png', 200, 200)])
            ->assertSessionHasNoErrors();

        $path = $user->fresh()->getRawOriginal('avatar');

        $this->assertNotSame('avatars/old.png', $path);
        Storage::disk('rustfs')->assertMissing('avatars/old.png');
        Storage::disk('rustfs')->assertExists($path);
    }

    public function test_removing_a_photo_clears_the_reference_and_the_file(): void
    {
        Storage::fake('rustfs');
        Storage::disk('rustfs')->put('avatars/old.png', 'png');

        $user = User::factory()->create(['avatar' => 'avatars/old.png']);

        $this->actingAs($user)
            ->delete('/profile/photo')
            ->assertSessionHasNoErrors();

        $this->assertNull($user->fresh()->getRawOriginal('avatar'));
        Storage::disk('rustfs')->assertMissing('avatars/old.png');
    }
}
