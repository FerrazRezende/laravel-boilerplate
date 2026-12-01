<?php

declare(strict_types=1);

namespace Modules\Permissions\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\UserInvitation;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function userWith(string ...$permissions): User
    {
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $user = User::factory()->create(['is_admin' => false]);
        $role = Role::create(['name' => 'Delegate '.uniqid(), 'guard_name' => 'web']);
        $role->syncPermissions($permissions);
        $user->assignRole($role);

        return $user;
    }

    public function test_an_admin_creates_a_role_with_permissions(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'posts.view', 'guard_name' => 'web']);

        $this->actingAs($this->admin())
            ->postJson('/system/roles', ['name' => 'Writers', 'permissions' => [$permission->id]])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Writers');

        $this->assertTrue(Role::findByName('Writers')->hasPermissionTo('posts.view'));
    }

    public function test_a_role_name_must_be_unique(): void
    {
        Role::create(['name' => 'Writers', 'guard_name' => 'web']);

        $this->actingAs($this->admin())
            ->postJson('/system/roles', ['name' => 'Writers'])
            ->assertUnprocessable();

        $this->assertSame(1, Role::where('name', 'Writers')->count());
    }

    public function test_granting_access_stays_admin_only_whatever_permissions_the_caller_holds(): void
    {
        $everything = $this->userWith(
            'roles.view', 'roles.create', 'roles.edit', 'roles.delete',
            'users.view', 'users.create', 'users.edit', 'users.delete',
        );
        $role = Role::create(['name' => 'Target', 'guard_name' => 'web']);
        $permission = Permission::firstOrCreate(['name' => 'posts.view', 'guard_name' => 'web']);
        $target = User::factory()->create();

        $this->actingAs($everything)->postJson('/system/roles', ['name' => 'Mine'])->assertNotFound();
        $this->actingAs($everything)->putJson("/system/roles/{$role->id}", ['name' => 'Renamed'])->assertNotFound();
        $this->actingAs($everything)->postJson("/system/roles/{$role->id}/permissions", ['permissions' => [$permission->id]])->assertNotFound();
        $this->actingAs($everything)->deleteJson("/system/roles/{$role->id}")->assertNotFound();
        $this->actingAs($everything)->putJson("/system/users/{$target->id}/role", ['role_id' => $role->id])->assertNotFound();
        $this->actingAs($everything)->postJson("/system/users/{$target->id}/permissions", ['permissions' => [$permission->id]])->assertNotFound();
        $this->actingAs($everything)->postJson("/system/users/{$target->id}/impersonate")->assertNotFound();

        $this->assertNull(Role::where('name', 'Mine')->first());
        $this->assertSame('Target', $role->fresh()->name);
        $this->assertCount(0, $role->fresh()->permissions);
        $this->assertCount(0, $target->fresh()->roles);
        $this->assertCount(0, $target->fresh()->permissions);
    }

    public function test_an_admin_updates_syncs_and_deletes_a_role(): void
    {
        $admin = $this->admin();
        $permission = Permission::firstOrCreate(['name' => 'posts.view', 'guard_name' => 'web']);
        $role = Role::create(['name' => 'Editor', 'guard_name' => 'web']);

        $this->actingAs($admin)->putJson("/system/roles/{$role->id}", ['name' => 'Chief Editor'])->assertOk();
        $this->assertSame('Chief Editor', $role->fresh()->name);

        $this->actingAs($admin)
            ->postJson("/system/roles/{$role->id}/permissions", ['permissions' => [$permission->id]])
            ->assertOk();
        $this->assertTrue($role->fresh()->hasPermissionTo('posts.view'));

        $this->actingAs($admin)->deleteJson("/system/roles/{$role->id}")->assertOk();
        $this->assertNull(Role::find($role->id));
    }

    public function test_an_admin_assigns_and_clears_a_users_role(): void
    {
        $admin = $this->admin();
        $role = Role::create(['name' => 'Editor', 'guard_name' => 'web']);
        $target = User::factory()->create();

        $this->actingAs($admin)->putJson("/system/users/{$target->id}/role", ['role_id' => $role->id])->assertOk();
        $this->assertTrue($target->fresh()->hasRole('Editor'));

        $this->actingAs($admin)->putJson("/system/users/{$target->id}/role", [])->assertOk();
        $this->assertCount(0, $target->fresh()->roles);
    }

    public function test_a_permission_denied_through_the_endpoint_stops_the_role_from_granting_it(): void
    {
        $viewUsers = Permission::firstOrCreate(['name' => 'users.view', 'guard_name' => 'web']);
        $delegate = $this->userWith('users.view');

        $this->actingAs($delegate)->get('/system/users')->assertOk();

        $this->actingAs($this->admin())
            ->postJson("/system/users/{$delegate->id}/permissions", ['denied_permissions' => [$viewUsers->id]])
            ->assertOk();

        $this->actingAs($delegate->fresh())->get('/system/users')->assertNotFound();
    }

    public function test_direct_permissions_granted_through_the_endpoint_open_the_screen(): void
    {
        $viewUsers = Permission::firstOrCreate(['name' => 'users.view', 'guard_name' => 'web']);
        $plain = $this->userWith();

        $this->actingAs($plain)->get('/system/users')->assertNotFound();

        $this->actingAs($this->admin())
            ->postJson("/system/users/{$plain->id}/permissions", ['permissions' => [$viewUsers->id]])
            ->assertOk();

        $this->actingAs($plain->fresh())->get('/system/users')->assertOk();
    }

    public function test_creating_a_user_needs_users_create_and_sends_the_invitation(): void
    {
        Notification::fake();

        $this->actingAs($this->userWith('users.view'))
            ->postJson('/system/users', ['name' => 'New', 'email' => 'new@x.test'])
            ->assertNotFound();
        $this->assertNull(User::where('email', 'new@x.test')->first());

        $this->actingAs($this->userWith('users.create'))
            ->postJson('/system/users', ['name' => 'New', 'email' => 'NEW@x.test'])
            ->assertCreated();

        $created = User::where('email', 'new@x.test')->firstOrFail();
        Notification::assertSentTo($created, UserInvitation::class);
    }

    public function test_an_admin_cannot_be_impersonated(): void
    {
        $admin = $this->admin();
        $other = $this->admin();

        $this->actingAs($admin)->post("/system/users/{$other->id}/impersonate")->assertSessionHasErrors('error');

        $this->assertAuthenticatedAs($admin);
    }

    public function test_stop_impersonating_without_an_impersonation_changes_nothing(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/system/stop-impersonating')->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_delegate_cannot_deactivate_the_last_active_admin(): void
    {
        $admin = $this->admin();

        $this->actingAs($this->userWith('users.delete'))
            ->deleteJson("/system/users/{$admin->id}")
            ->assertUnprocessable();

        $this->assertTrue($admin->fresh()->isActive());
    }
}
