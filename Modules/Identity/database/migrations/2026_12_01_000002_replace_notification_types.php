<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The old types came from another project and nothing here emits them; rows
// that carry one would fail the enum cast.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('user_notifications')
            ->whereIn('type', ['database_created', 'database_failed', 'schema_changed', 'backup_completed'])
            ->update(['type' => 'info']);
    }

    public function down(): void {}
};
