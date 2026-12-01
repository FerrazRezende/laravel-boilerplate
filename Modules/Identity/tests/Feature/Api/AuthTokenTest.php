<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Feature\Api;

use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Identity\Models\User;
use Tests\TestCase;

class AuthTokenTest extends TestCase
{
    use RefreshDatabase;

    private const DEVICE = ['device_name' => 'Pixel 9'];

    private function login(User $user, string $password = 'password'): TestResponse
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => $password, ...self::DEVICE]);
    }

    private function bearer(string $token): self
    {
        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_login_returns_a_token_that_authenticates_later_requests(): void
    {
        $user = User::factory()->create();

        $token = $this->login($user)
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->json('token');

        $this->assertNotEmpty($token);
        $this->bearer($token)->getJson('/api/v1/features')->assertOk();
        $this->assertSame('Pixel 9', $user->tokens()->firstOrFail()->name);
    }

    public function test_a_request_without_a_token_is_unauthenticated(): void
    {
        $this->getJson('/api/v1/features')->assertUnauthorized();
    }

    public function test_the_token_expires_after_the_configured_minutes(): void
    {
        config()->set('sanctum.expiration', 60);
        $user = User::factory()->create();

        $response = $this->login($user)->assertOk();
        $token = $response->json('token');

        $this->assertEqualsWithDelta(now()->addMinutes(60)->timestamp, strtotime($response->json('expires_at')), 5);

        $this->travel(61)->minutes();
        $this->app['auth']->forgetGuards();

        $this->bearer($token)->getJson('/api/v1/features')->assertUnauthorized();
    }

    public function test_a_wrong_password_is_refused_without_issuing_a_token(): void
    {
        $user = User::factory()->create();

        $this->login($user, 'wrong')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => trans('auth.failed')]);

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_a_deactivated_user_gets_the_same_error_as_a_wrong_password(): void
    {
        $user = User::factory()->inactive()->create();

        $this->login($user)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => trans('auth.failed')]);

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_the_login_is_locked_after_five_failed_attempts(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $ignored) {
            $this->login($user, 'wrong')->assertUnprocessable();
        }

        $response = $this->login($user)->assertUnprocessable();

        $this->assertNotSame(trans('auth.failed'), $response->json('errors.email.0'));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_the_device_name_is_required(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('device_name');
    }

    public function test_registration_creates_the_user_and_returns_a_working_token(): void
    {
        Event::fake([Registered::class]);

        $token = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ana',
            'email' => 'ANA@x.test',
            'password' => 'a-strong-password',
            'password_confirmation' => 'a-strong-password',
            ...self::DEVICE,
        ])->assertCreated()->json('token');

        $user = User::where('email', 'ana@x.test')->firstOrFail();
        $this->assertSame('Ana', $user->name);
        Event::assertDispatched(Registered::class);
        $this->bearer($token)->getJson('/api/v1/features')->assertOk();
    }

    public function test_registration_validates_like_the_web(): void
    {
        $taken = User::factory()->create();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Ana',
            'email' => $taken->email,
            'password' => 'short',
            'password_confirmation' => 'different',
            ...self::DEVICE,
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_registration_answers_404_when_registration_is_off(): void
    {
        config()->set('auth.registration', false);

        $this->postJson('/api/v1/auth/register', [])->assertNotFound();
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Ana',
            'email' => 'ana@x.test',
            'password' => 'a-strong-password',
            'password_confirmation' => 'a-strong-password',
            ...self::DEVICE,
        ])->assertNotFound();

        $this->assertNull(User::where('email', 'ana@x.test')->first());
        $this->postJson('/api/v1/auth/login', [])->assertUnprocessable();
    }

    public function test_logout_revokes_only_the_token_that_was_used(): void
    {
        $user = User::factory()->create();
        $phone = $this->login($user)->json('token');
        $this->app['auth']->forgetGuards();
        $laptop = $this->login($user)->json('token');
        $this->app['auth']->forgetGuards();

        $this->bearer($phone)->postJson('/api/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();

        $this->assertSame(1, $user->tokens()->count());
        $this->bearer($phone)->getJson('/api/v1/features')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->bearer($laptop)->getJson('/api/v1/features')->assertOk();
    }

    public function test_deactivating_a_user_revokes_their_tokens(): void
    {
        $user = User::factory()->create();
        $this->login($user)->assertOk();
        $this->assertSame(1, PersonalAccessToken::count());

        $user->deactivateUnlessLastAdmin();

        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_a_token_of_a_user_deactivated_by_other_means_stops_working(): void
    {
        $user = User::factory()->create();
        $token = $this->login($user)->json('token');
        $this->app['auth']->forgetGuards();

        $user->forceFill(['active' => false])->save();

        $this->bearer($token)->getJson('/api/v1/features')->assertUnauthorized();
    }

    public function test_the_api_answers_preflight_for_a_webview_origin_only(): void
    {
        $this->options('/api/v1/auth/login', [], [
            'Origin' => 'tauri://localhost',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'authorization,content-type',
        ])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'tauri://localhost');

        $this->options('/api/v1/auth/login', [], [
            'Origin' => 'https://evil.example',
            'Access-Control-Request-Method' => 'POST',
        ])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_the_api_never_allows_credentialed_requests(): void
    {
        $response = $this->options('/api/v1/auth/login', [], [
            'Origin' => 'tauri://localhost',
            'Access-Control-Request-Method' => 'POST',
        ]);

        $response->assertHeaderMissing('Access-Control-Allow-Credentials');
    }

    public function test_errors_are_json_even_without_an_accept_header(): void
    {
        $user = User::factory()->create();

        $this->post('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong', ...self::DEVICE])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->get('/api/v1/features')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_registration_is_throttled(): void
    {
        foreach (range(1, 10) as $i) {
            $this->postJson('/api/v1/auth/register', [])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/register', [])->assertStatus(429);
    }

    public function test_changing_the_password_revokes_every_token(): void
    {
        $user = User::factory()->create();
        $token = $this->login($user)->json('token');
        $this->app['auth']->forgetGuards();

        $user->update(['password' => 'a-brand-new-password']);

        $this->bearer($token)->getJson('/api/v1/features')->assertUnauthorized();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_updating_other_fields_keeps_the_tokens(): void
    {
        $user = User::factory()->create();
        $this->login($user)->assertOk();

        $user->update(['name' => 'Renamed']);

        $this->assertSame(1, $user->tokens()->count());
    }
}
