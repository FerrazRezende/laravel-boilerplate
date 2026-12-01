<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Identity\Database\Seeders\UserSeeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Seeders are for development only. Anything production needs is data a
        // migration inserts (see the Permissions module's roles migration).
        if (app()->isProduction()) {
            $this->command?->warn('DatabaseSeeder skipped: seeders never run in production.');

            return;
        }

        $this->call([
            UserSeeder::class,
        ]);
    }
}
