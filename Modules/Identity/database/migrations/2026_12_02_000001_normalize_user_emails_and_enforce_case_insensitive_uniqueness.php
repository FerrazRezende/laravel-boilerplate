<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);
        });

        DB::table('users')->update(['email' => DB::raw('lower(email)')]);

        // The old plain unique index allowed "Ana@x" and "ana@x" side by side.
        // Renaming the later accounts keeps every user while freeing the index.
        $duplicates = DB::table('users')
            ->select('email')
            ->groupBy('email')
            ->havingRaw('count(*) > 1')
            ->pluck('email');

        foreach ($duplicates as $email) {
            $ids = DB::table('users')
                ->where('email', $email)
                ->orderBy('created_at')
                ->orderBy('id')
                ->pluck('id')
                ->slice(1);

            [$local, $domain] = array_pad(explode('@', $email, 2), 2, 'example.invalid');

            foreach ($ids as $id) {
                DB::table('users')
                    ->where('id', $id)
                    ->update(['email' => $local.'+duplicate-'.$id.'@'.$domain]);
            }
        }

        DB::statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (lower(email))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_email_lower_unique');

        Schema::table('users', function (Blueprint $table) {
            $table->unique('email');
        });
    }
};
