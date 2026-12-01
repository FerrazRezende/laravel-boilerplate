<?php

declare(strict_types=1);

namespace Modules\Permissions\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleControllerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_updating_a_role_without_the_permissions_field_keeps_them(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'posts.view', 'guard_name' => 'web']);
        $role = Role::create(['name' => 'Editor', 'guard_name' => 'web']);
        $role->syncPermissions([$permission]);

        $this->actingAs($this->admin())
            ->putJson("/system/roles/{$role->id}", ['name' => 'Content Editor'])
            ->assertOk();

        $role->refresh();
        $this->assertSame('Content Editor', $role->name);
        $this->assertTrue($role->hasPermissionTo('posts.view'));
    }

    public function test_an_empty_permissions_array_explicitly_clears_the_role(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'posts.view', 'guard_name' => 'web']);
        $role = Role::create(['name' => 'Editor', 'guard_name' => 'web']);
        $role->syncPermissions([$permission]);

        $this->actingAs($this->admin())
            ->putJson("/system/roles/{$role->id}", ['name' => 'Editor', 'permissions' => []])
            ->assertOk();

        $this->assertCount(0, $role->fresh()->permissions);
    }

    public function test_deleting_a_role_that_has_users_answers_unprocessable_in_json(): void
    {
        $role = Role::create(['name' => 'Editor', 'guard_name' => 'web']);
        User::factory()->create()->assignRole($role);

        $this->actingAs($this->admin())
            ->deleteJson("/system/roles/{$role->id}")
            ->assertUnprocessable();

        $this->assertNotNull($role->fresh());
    }

    public function test_a_permission_cannot_be_both_direct_and_denied(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'posts.view', 'guard_name' => 'web']);
        $user = User::factory()->create();

        $this->actingAs($this->admin())
            ->postJson("/system/users/{$user->id}/permissions", [
                'permissions' => [$permission->id],
                'denied_permissions' => [$permission->id],
            ])
            ->assertOk();

        $user->refresh();
        $this->assertCount(0, $user->permissions);
        $this->assertSame([$permission->id], array_map('intval', $user->denied_permissions));
    }
}
