<?php

declare(strict_types=1);

namespace Modules\Presence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Modules\Identity\Models\User;
use Modules\Presence\Enums\UserStatusEnum;
use Modules\Presence\Events\UserStatusUpdatedEvent;
use Modules\Presence\Services\UserStatusService;
use Tests\TestCase;

class UserStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/user/status')->assertUnauthorized();
    }

    public function test_a_user_with_no_status_yet_defaults_to_online(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/user/status')
            ->assertOk()
            ->assertJson(['status' => 'online']);
    }

    public function test_a_user_can_set_their_status(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/user/status', ['status' => 'busy'])
            ->assertOk()
            ->assertJson(['status' => 'busy']);

        $this->actingAs($user)
            ->getJson('/api/user/status')
            ->assertOk()
            ->assertJson(['status' => 'busy']);
    }

    public function test_setting_status_broadcasts_the_change(): void
    {
        Event::fake([UserStatusUpdatedEvent::class]);

        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/user/status', [
            'status' => 'away',
            'message' => 'Back in 10',
        ])->assertOk();

        Event::assertDispatched(
            UserStatusUpdatedEvent::class,
            fn (UserStatusUpdatedEvent $event) => $event->user->is($user)
                && $event->status->value === 'away'
                && $event->message === 'Back in 10',
        );
    }

    public function test_setting_status_logs_an_activity_with_the_transition(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/user/status', ['status' => 'busy']);

        $this->assertDatabaseHas('user_activities', [
            'user_id' => $user->id,
            'activity_type' => 'status_changed',
            'from_status' => 'online',
            'to_status' => 'busy',
        ]);
    }

    public function test_rapid_status_changes_end_on_the_last_value(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/user/status', ['status' => 'busy'])->assertOk();
        $this->actingAs($user)->postJson('/api/user/status', ['status' => 'away'])->assertOk();

        $this->assertSame('away', app(UserStatusService::class)->getStatus($user)->value);
    }

    public function test_a_chosen_status_does_not_expire_back_to_online(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/user/status', ['status' => 'busy'])->assertOk();

        $this->assertSame(-1, Redis::ttl("user:{$user->id}:status"));
    }

    public function test_multiple_statuses_are_read_together(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $service = app(UserStatusService::class);
        $service->setStatus($alice, UserStatusEnum::BUSY);
        $service->setStatus($bob, UserStatusEnum::AWAY);

        $this->assertSame(
            [$alice->id => 'busy', $bob->id => 'away'],
            $service->getMultipleStatuses([$alice->id, $bob->id]),
        );
    }

    public function test_an_unknown_status_value_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/user/status', ['status' => 'on-fire'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }
}
