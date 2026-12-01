<?php

declare(strict_types=1);

namespace Modules\Permissions\Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DefaultRolesMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migrate_alone_creates_the_default_roles_and_permissions(): void
    {
        $this->assertSame(['Full Access', 'Read Only'], Role::orderBy('name')->pluck('name')->all());
        $this->assertTrue(Permission::where('name', 'users.view')->exists());
        $this->assertSame(7, Role::findByName('Full Access')->permissions()->count());
        $this->assertSame(
            ['features.view', 'roles.view', 'users.view'],
            Role::findByName('Read Only')->permissions()->orderBy('name')->pluck('name')->all(),
        );
    }

    public function test_the_dev_seeders_can_run_twice_and_read_only_goes_to_regular_users(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(11, User::count());
        $this->assertTrue(User::where('email', 'alice@boilerplate.com')->first()->hasRole('Read Only'));
        $this->assertFalse(User::where('email', 'admin@boilerplate.com')->first()->hasRole('Read Only'));
    }

    public function test_no_seeder_runs_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, User::count());
    }
}
