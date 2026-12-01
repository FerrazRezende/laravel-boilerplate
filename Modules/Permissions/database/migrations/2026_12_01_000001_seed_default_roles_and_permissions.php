<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Modules\Permissions\Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\PermissionRegistrar;

// Roles and permissions are data the app cannot run without, so they ship as a
// migration: seeders never run in production, migrations always do.
return new class extends Migration
{
    public function up(): void
    {
        (new RolePermissionSeeder)->run();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // The rows are referenced by users and policies, so rolling back would
    // orphan assignments; the tables are dropped by their own migration.
    public function down(): void {}
};
