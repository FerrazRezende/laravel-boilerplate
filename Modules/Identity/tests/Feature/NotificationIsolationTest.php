<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Models\Notification;
use Modules\Identity\Models\User;
use Tests\TestCase;

class NotificationIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function notify(User $user, string $title): Notification
    {
        return Notification::create([
            'user_id' => $user->id,
            'type' => 'schema_changed',
            'title' => $title,
            'message' => 'Body',
        ]);
    }

    public function test_the_list_and_the_unread_count_only_cover_the_signed_in_user(): void
    {
        $mine = User::factory()->create();
        $theirs = User::factory()->create();
        $this->notify($mine, 'Mine');
        $this->notify($theirs, 'Theirs 1');
        $this->notify($theirs, 'Theirs 2');

        $this->actingAs($mine)->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Mine');

        $this->actingAs($mine)->getJson('/api/notifications/unread-count')
            ->assertOk()
            ->assertExactJson(['count' => 1]);
    }

    public function test_mark_all_as_read_leaves_other_users_notifications_unread(): void
    {
        $mine = User::factory()->create();
        $theirs = User::factory()->create();
        $this->notify($mine, 'Mine');
        $other = $this->notify($theirs, 'Theirs');

        $this->actingAs($mine)->postJson('/api/notifications/read-all')->assertOk();

        $this->assertSame(0, Notification::forUser($mine)->unread()->count());
        $this->assertFalse($other->fresh()->read);
        $this->assertNull($other->fresh()->read_at);
    }

    public function test_guests_cannot_read_notifications(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->getJson('/api/notifications/unread-count')->assertUnauthorized();
        $this->postJson('/api/notifications/read-all')->assertUnauthorized();
    }
}
