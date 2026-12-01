<?php

declare(strict_types=1);

namespace Modules\Permissions\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserListPaginationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_the_users_list_sends_pagination_links_and_meta(): void
    {
        $admin = $this->admin();
        User::factory()->count(25)->create();

        $this->actingAs($admin)
            ->getJson('/system/users')
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.total', 26)
            ->assertJsonStructure(['links', 'meta']);

        $this->actingAs($admin)
            ->get('/system/users')
            ->assertInertia(fn ($page) => $page
                ->has('users.data', 20)
                ->where('users.meta.total', 26)
                ->has('users.links')
                ->etc());
    }

    public function test_a_role_can_be_removed_from_a_user(): void
    {
        $admin = $this->admin();
        $role = Role::create(['name' => 'Editor', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($admin)
            ->putJson("/system/users/{$user->id}/role", ['role_id' => null])
            ->assertOk();

        $this->assertCount(0, $user->fresh()->roles);
    }

    public function test_the_permissions_screen_does_not_silently_truncate(): void
    {
        $admin = $this->admin();

        foreach (range(1, 60) as $i) {
            Permission::create(['name' => "extra.permission{$i}", 'guard_name' => 'web']);
        }

        foreach (range(1, 25) as $i) {
            Role::create(['name' => "Role {$i}", 'guard_name' => 'web']);
        }

        $totalPermissions = Permission::count();

        $this->actingAs($admin)
            ->get('/system/permissions')
            ->assertInertia(fn ($page) => $page
                ->has('permissions', $totalPermissions)
                ->has('roles', 20)
                ->where('rolesPagination.last_page', 2)
                ->etc());
    }
}
