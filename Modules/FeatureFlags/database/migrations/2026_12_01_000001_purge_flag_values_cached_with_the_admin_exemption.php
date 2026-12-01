<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Laravel\Pennant\Feature;

// Pennant stores each resolved value. Admins were resolved as "on" for every
// flag, and those rows would keep winning after the exemption was removed.
return new class extends Migration
{
    public function up(): void
    {
        Feature::purge();
    }

    public function down(): void {}
};
