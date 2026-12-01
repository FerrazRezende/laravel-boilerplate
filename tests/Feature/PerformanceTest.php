<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Identity\Models\User;
use Tests\TestCase;

class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_translation_dictionary_is_cached_between_requests(): void
    {
        Cache::flush();

        $this->actingAs(User::factory()->create())
            ->get('/profile')
            ->assertOk();

        $keys = array_keys(Cache::getStore()->all());

        $this->assertNotEmpty(
            array_filter($keys, fn (string $key) => str_starts_with($key, 'inertia.translations.')),
            'o dicionário de traduções não foi cacheado',
        );
    }

    public function test_the_avatar_proxy_answers_with_one_query_and_a_cacheable_redirect(): void
    {
        Storage::fake('rustfs_public');
        Storage::disk('rustfs_public')->buildTemporaryUrlsUsing(
            fn (string $path) => "https://files.test/{$path}",
        );

        $user = User::factory()->create(['avatar' => 'avatars/user.png']);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($user)->get("/avatars/{$user->id}");

        $response->assertRedirect('https://files.test/avatars/user.png');
        $this->assertSame('"'.md5('avatars/user.png').'"', $response->headers->get('ETag'));
        $this->assertStringContainsString('max-age=600', (string) $response->headers->get('Cache-Control'));
        $userQueries = array_filter(
            DB::getQueryLog(),
            fn (array $query) => str_contains($query['query'], 'from "users"'),
        );

        $this->assertLessThanOrEqual(1, count($userQueries), 'o proxy do avatar repete a busca do usuário');
    }
}
