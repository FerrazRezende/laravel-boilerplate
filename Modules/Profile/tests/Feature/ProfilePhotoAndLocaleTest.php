<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Identity\Models\User;
use Tests\TestCase;

class ProfilePhotoAndLocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('rustfs');
    }

    public function test_an_upload_stores_the_photo_and_points_the_avatar_at_it(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/profile/photo', ['photo' => UploadedFile::fake()->image('me.png', 200, 200)])
            ->assertSessionHasNoErrors();

        $path = $user->fresh()->getRawOriginal('avatar');

        $this->assertNotNull($path);
        Storage::disk('rustfs')->assertExists($path);
    }

    public function test_an_invalid_photo_is_rejected_and_the_avatar_is_untouched(): void
    {
        $user = User::factory()->create(['avatar' => null]);

        $rejected = [
            'not an image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
            'gif' => UploadedFile::fake()->image('anim.gif', 200, 200),
            'too small' => UploadedFile::fake()->image('tiny.png', 50, 50),
            'too large in pixels' => UploadedFile::fake()->image('huge.png', 2500, 2500),
            'too heavy' => UploadedFile::fake()->image('heavy.png', 200, 200)->size(3000),
        ];

        foreach ($rejected as $photo) {
            $this->flushSession();
            $this->actingAs($user)
                ->post('/profile/photo', ['photo' => $photo])
                ->assertSessionHasErrors('photo');
        }

        $this->assertNull($user->fresh()->getRawOriginal('avatar'));
        $this->assertSame([], Storage::disk('rustfs')->allFiles());
    }

    public function test_guests_cannot_upload_or_read_avatars(): void
    {
        $user = User::factory()->create(['avatar' => 'avatars/x.png']);

        $this->post('/profile/photo', ['photo' => UploadedFile::fake()->image('me.png', 200, 200)])->assertRedirect('/login');
        $this->get("/avatars/{$user->id}")->assertRedirect('/login');
    }

    public function test_an_avatar_request_for_a_user_without_photo_is_a_404(): void
    {
        $viewer = User::factory()->create();
        $withoutPhoto = User::factory()->create(['avatar' => null]);

        $this->actingAs($viewer)->get("/avatars/{$withoutPhoto->id}")->assertNotFound();
        $this->actingAs($viewer)->get('/avatars/does-not-exist')->assertNotFound();
    }

    public function test_the_locale_is_saved_on_the_user_and_in_the_session(): void
    {
        $user = User::factory()->create(['locale' => 'pt']);

        $this->actingAs($user)
            ->patchJson('/profile/locale', ['locale' => 'es'])
            ->assertOk()
            ->assertExactJson(['locale' => 'es']);

        $this->assertSame('es', $user->fresh()->locale);
        $this->assertSame('es', session('locale'));
    }

    public function test_an_unsupported_locale_is_rejected_and_nothing_changes(): void
    {
        $user = User::factory()->create(['locale' => 'pt']);

        $this->actingAs($user)
            ->patchJson('/profile/locale', ['locale' => 'xx'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('locale');

        $this->assertSame('pt', $user->fresh()->locale);
    }

    public function test_a_guest_cannot_change_a_profile_locale(): void
    {
        $this->patchJson('/profile/locale', ['locale' => 'es'])->assertUnauthorized();
    }
}
