<?php

declare(strict_types=1);

namespace Modules\Permissions\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PolicyAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $role = Role::create(['name' => 'Delegate '.uniqid(), 'guard_name' => 'web']);
        $role->syncPermissions($permissions);
        $user->assignRole($role);

        return $user;
    }

    public function test_without_the_permission_each_screen_answers_404(): void
    {
        $user = $this->userWith();
        $target = User::factory()->create();

        $this->actingAs($user)->get('/system/users')->assertNotFound();
        $this->actingAs($user)->get("/system/users/{$target->id}")->assertNotFound();
        $this->actingAs($user)->get('/system/permissions')->assertNotFound();
        $this->actingAs($user)->get('/system/features')->assertNotFound();
        $this->actingAs($user)->get('/system/roles/create')->assertNotFound();
    }

    public function test_with_the_permission_the_screen_opens(): void
    {
        $target = User::factory()->create();

        $this->actingAs($this->userWith('users.view'))->get('/system/users')->assertOk();
        $this->actingAs($this->userWith('users.view'))->get("/system/users/{$target->id}")->assertOk();
        $this->actingAs($this->userWith('roles.view'))->get('/system/permissions')->assertOk();
        $this->actingAs($this->userWith('features.view'))->get('/system/features')->assertOk();
    }

    public function test_admin_passes_every_policy(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get('/system/users')->assertOk();
        $this->actingAs($admin)->get('/system/permissions')->assertOk();
        $this->actingAs($admin)->get('/system/features')->assertOk();
        $this->actingAs($admin)->get('/system/roles/create')->assertOk();
    }

    public function test_a_delegated_editor_cannot_grant_access_or_manage_roles(): void
    {
        $editor = $this->userWith('users.view', 'users.edit', 'users.create', 'roles.view');
        $target = User::factory()->create();
        $role = Role::create(['name' => 'Target', 'guard_name' => 'web']);

        $this->actingAs($editor)->put("/system/users/{$target->id}/role", ['role_id' => $role->id])->assertNotFound();
        $this->actingAs($editor)->postJson("/system/users/{$target->id}/permissions", ['permissions' => []])->assertNotFound();
        $this->actingAs($editor)->postJson('/system/users', ['name' => 'N', 'email' => 'n@x.test', 'role_id' => $role->id])->assertNotFound();
        $this->actingAs($editor)->postJson('/system/roles', ['name' => 'Mine'])->assertNotFound();
        $this->actingAs($editor)->deleteJson("/system/roles/{$role->id}")->assertNotFound();
        $this->actingAs($editor)->postJson("/system/users/{$target->id}/impersonate")->assertNotFound();
    }

    public function test_users_edit_updates_a_user_and_users_delete_deactivates(): void
    {
        $target = User::factory()->create(['active' => true]);

        $this->actingAs($this->userWith('users.edit'))
            ->putJson("/system/users/{$target->id}", ['name' => 'Renamed', 'email' => $target->email])
            ->assertOk();
        $this->assertSame('Renamed', $target->fresh()->name);

        $this->actingAs($this->userWith('users.view'))->deleteJson("/system/users/{$target->id}")->assertNotFound();
        $this->actingAs($this->userWith('users.delete'))->deleteJson("/system/users/{$target->id}")->assertOk();
        $this->assertFalse($target->fresh()->active);
    }

    public function test_the_unique_email_check_uses_the_route_user_not_a_body_field(): void
    {
        $other = User::factory()->create(['email' => 'taken@x.test']);
        $target = User::factory()->create();

        $this->actingAs($this->userWith('users.edit'))
            ->putJson("/system/users/{$target->id}", ['name' => 'N', 'email' => 'taken@x.test', 'user' => ['id' => $other->id]])
            ->assertUnprocessable();
    }

    public function test_features_edit_toggles_a_flag(): void
    {
        $this->actingAs($this->userWith('features.view'))->postJson('/system/features/ai/activate', ['strategy' => 'all'])->assertNotFound();
        $this->actingAs($this->userWith('features.edit'))->postJson('/system/features/ai/activate', ['strategy' => 'all'])->assertOk();
    }
}
