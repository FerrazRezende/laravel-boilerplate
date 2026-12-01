<?php

declare(strict_types=1);

namespace Modules\Ai\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\FeatureFlags\Services\FeatureFlagService;
use Modules\Identity\Models\User;
use Tests\TestCase;

class PublicChatFlagTest extends TestCase
{
    use RefreshDatabase;

    public function test_with_the_ai_flag_off_the_public_chat_does_not_answer(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        app(FeatureFlagService::class)->deactivate('ai', $admin);

        $this->postJson('/ai/public-chat', ['message' => 'hello'])->assertNotFound();
    }
}
