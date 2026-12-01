<?php

namespace Modules\Identity\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\Identity\Models\User;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Every account below shares the password "password". In production
        // that is a known admin login, so create the first admin by hand there.
        if (app()->isProduction()) {
            $this->command?->warn('UserSeeder skipped: it only creates demo accounts.');

            return;
        }

        $this->account('Admin', 'admin@boilerplate.com', isAdmin: true);

        // No default roles - admin creates them via UI
        $users = [
            ['name' => 'Alice Santos', 'email' => 'alice@boilerplate.com'],
            ['name' => 'Bob Ferreira', 'email' => 'bob@boilerplate.com'],
            ['name' => 'Carlos Lima', 'email' => 'carlos@boilerplate.com'],
            ['name' => 'Diana Costa', 'email' => 'diana@boilerplate.com'],
            ['name' => 'Eduardo Silva', 'email' => 'eduardo@boilerplate.com'],
            ['name' => 'Fernanda Rocha', 'email' => 'fernanda@boilerplate.com'],
            ['name' => 'Gabriel Mendes', 'email' => 'gabriel@boilerplate.com'],
            ['name' => 'Helena Alves', 'email' => 'helena@boilerplate.com'],
            ['name' => 'Igor Nascimento', 'email' => 'igor@boilerplate.com'],
            ['name' => 'Julia Oliveira', 'email' => 'julia@boilerplate.com'],
        ];

        foreach ($users as $userData) {
            $this->account($userData['name'], $userData['email'], isAdmin: false);
        }
    }

    // Looks the account up first so running the seeder twice is harmless.
    private function account(string $name, string $email, bool $isAdmin): void
    {
        $user = User::where('email', $email)->first() ?? User::forceCreate([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_admin' => $isAdmin,
            'active' => true,
            'password_changed_at' => now(),
        ]);

        if (! $isAdmin) {
            $user->assignRole('Read Only');
        }
    }
}
