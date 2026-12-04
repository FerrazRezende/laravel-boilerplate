<?php

declare(strict_types=1);

namespace Modules\Presence\Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Identity\Models\User;
use Modules\Presence\Events\UserStatusUpdatedEvent;
use Tests\TestCase;

class StatusApiTest extends TestCase
{
    use RefreshDatabase;

    private function changeStatus(User $user, string $status, ?string $key = null)
    {
        // One app serves every request in a test, and its guard remembers the first user.
        $this->app['auth']->forgetGuards();

        $headers = ['Authorization' => 'Bearer '.$user->createToken('Pixel 9')->plainTextToken];

        if ($key !== null) {
            $headers['Idempotency-Key'] = $key;
        }

        return $this->withHeaders($headers)->putJson('/api/v1/presence/status', ['status' => $status]);
    }

    public function test_it_sets_the_status_and_broadcasts_it(): void
    {
        Event::fake([UserStatusUpdatedEvent::class]);
        $user = User::factory()->create();

        $this->changeStatus($user, 'busy')->assertOk()->assertJsonPath('status', 'busy');

        Event::assertDispatched(UserStatusUpdatedEvent::class, fn ($event) => $event->user->is($user) && $event->status->value === 'busy');
    }

    public function test_an_unknown_status_is_a_422(): void
    {
        $this->changeStatus(User::factory()->create(), 'sleeping')->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_it_needs_a_token(): void
    {
        $this->putJson('/api/v1/presence/status', ['status' => 'busy'])->assertUnauthorized();
    }

    public function test_a_retry_with_the_same_key_answers_from_the_first_request_and_does_not_run_again(): void
    {
        Event::fake([UserStatusUpdatedEvent::class]);
        $user = User::factory()->create();

        $first = $this->changeStatus($user, 'busy', 'abc-123')->assertOk();
        $retry = $this->changeStatus($user, 'busy', 'abc-123')->assertOk()->assertHeader('Idempotency-Replayed', 'true');

        $this->assertSame($first->json(), $retry->json());
        Event::assertDispatchedTimes(UserStatusUpdatedEvent::class, 1);
    }

    public function test_a_different_key_is_a_new_request(): void
    {
        Event::fake([UserStatusUpdatedEvent::class]);
        $user = User::factory()->create();

        $this->changeStatus($user, 'busy', 'one')->assertOk();
        $this->changeStatus($user, 'away', 'two')->assertOk()->assertHeaderMissing('Idempotency-Replayed');

        Event::assertDispatchedTimes(UserStatusUpdatedEvent::class, 2);
    }

    public function test_a_replayed_validation_error_stays_a_422(): void
    {
        $user = User::factory()->create();

        $this->changeStatus($user, 'sleeping', 'bad-1')->assertUnprocessable();
        $this->changeStatus($user, 'sleeping', 'bad-1')->assertUnprocessable()->assertHeader('Idempotency-Replayed', 'true');
    }

    public function test_the_same_key_from_another_user_is_not_a_replay(): void
    {
        Event::fake([UserStatusUpdatedEvent::class]);

        $this->changeStatus(User::factory()->create(), 'busy', 'shared')->assertOk();
        $this->changeStatus(User::factory()->create(), 'busy', 'shared')->assertOk()->assertHeaderMissing('Idempotency-Replayed');

        Event::assertDispatchedTimes(UserStatusUpdatedEvent::class, 2);
    }
}
