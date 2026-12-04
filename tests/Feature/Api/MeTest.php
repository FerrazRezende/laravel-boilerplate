<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Contracts\MobileSessionContributor;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;
use Modules\Identity\Models\User;
use Tests\TestCase;

class MeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_request_without_a_token_is_unauthenticated(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_it_matches_what_the_web_shares_with_inertia(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $request = Request::create('/');
        $request->setUserResolver(fn () => $user);
        $web = (new HandleInertiaRequests)->share($request);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertExactJson([
                'user' => json_decode(json_encode($web['auth']['user']), true),
                'permissions' => $web['userPermissions'],
                'features' => $web['activeFeatures'],
                'status' => $web['userStatus'],
            ]);
    }

    public function test_a_new_module_contributes_without_touching_the_core(): void
    {
        $this->app->bind('test.contributor', fn () => new class implements MobileSessionContributor
        {
            public function key(): string
            {
                return 'tickets';
            }

            public function payload(User $user): array
            {
                return ['open' => 3];
            }
        });
        $this->app->tag('test.contributor', MobileSessionContributor::class);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('tickets.open', 3);
    }
}
