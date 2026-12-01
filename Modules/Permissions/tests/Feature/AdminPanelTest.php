<?php

declare(strict_types=1);

namespace Modules\Permissions\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Modules\Identity\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_every_system_route_answers_404_to_a_user_with_no_permissions(): void
    {
        // A route added later without a Policy or the admin middleware would
        // answer something else to this user, and fail here.
        $user = User::factory()->create(['is_admin' => false]);
        $target = User::factory()->create();
        $role = Role::create(['name' => 'Sweep', 'guard_name' => 'web']);
        $params = ['user' => $target->id, 'role' => $role->id, 'feature' => 'ai', 'userId' => $target->id];

        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'system/'))
            ->reject(fn ($route) => $route->uri() === 'system/stop-impersonating')
            ->reject(fn ($route) => str_starts_with($route->uri(), 'system/jobs'));

        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            $uri = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $params[$m[1]] ?? '1', $route->uri());
            $method = $route->methods()[0];

            $this->actingAs($user)->json($method, '/'.$uri)->assertNotFound("{$method} /{$uri}");
        }
    }

    public function test_non_admins_cannot_write_to_the_system_area(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();

        $this->actingAs($user)->put("/system/users/{$target->id}", [
            'name' => 'Changed',
            'email' => $target->email,
        ])->assertNotFound();

        $this->actingAs($user)->post("/system/users/{$target->id}/impersonate")->assertNotFound();

        $this->assertNotSame('Changed', $target->fresh()->name);
    }

    public function test_the_last_active_admin_cannot_be_deactivated(): void
    {
        $admin = $this->admin();

        // An inactive admin cannot sign in, so it does not count as a spare.
        User::factory()->inactive()->create(['is_admin' => true]);

        $this->actingAs($admin)->deleteJson("/system/users/{$admin->id}")->assertUnprocessable();
        $this->actingAs($admin)->putJson("/system/users/{$admin->id}", [
            'name' => $admin->name,
            'email' => $admin->email,
            'active' => false,
        ])->assertUnprocessable();

        $this->assertTrue($admin->fresh()->isActive());
    }

    public function test_an_admin_can_be_deactivated_while_another_remains(): void
    {
        $admin = $this->admin();
        $other = $this->admin();

        $this->actingAs($admin)->deleteJson("/system/users/{$other->id}")->assertOk();

        $this->assertFalse($other->fresh()->isActive());
    }

    public function test_user_search_ignores_case(): void
    {
        User::factory()->create(['name' => 'Maria Souza']);

        $this->actingAs($this->admin())
            ->getJson('/system/users?search=maria')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Maria Souza']);
    }

    public function test_activity_page_size_is_capped(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->getJson("/system/users/{$admin->id}/activities?per_page=100000")
            ->assertOk()
            ->assertJsonPath('per_page', 100);
    }

    public function test_impersonation_round_trip(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        $this->actingAs($admin)->post("/system/users/{$user->id}/impersonate")->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        // The impersonated user is not an admin, and is still the one who
        // has to be able to stop.
        $this->post('/system/stop-impersonating')->assertRedirect('/system/users');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_deactivated_user_cannot_be_impersonated(): void
    {
        $admin = $this->admin();
        $user = User::factory()->inactive()->create();

        $this->actingAs($admin)->post("/system/users/{$user->id}/impersonate")->assertSessionHasErrors('error');

        $this->assertAuthenticatedAs($admin);
    }

    public function test_deleting_the_impersonated_user_ends_the_impersonation(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        $this->actingAs($admin)->post("/system/users/{$user->id}/impersonate");
        $this->assertAuthenticatedAs($user);

        $user->delete();

        $this->get('/dashboard')->assertOk();

        $this->assertAuthenticatedAs($admin);
        $this->assertFalse(session()->has('impersonating_id'));
    }
}
