<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Existing installations may have the original ON DELETE SET NULL
        // constraint. Dropping it prevents an account deletion from mutating
        // an append-only audit row through a cascading foreign-key update.
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE audit_events DROP CONSTRAINT IF EXISTS audit_events_user_id_foreign');
        }
        // The SQLite foundation schema intentionally has no audit actor FK,
        // so there is nothing to remove on that driver. Other non-PG drivers
        // likewise must not receive PostgreSQL-specific DDL.
    }

    public function down(): void
    {
        // Deliberately do not restore the foreign key. Audit actor IDs are
        // historical references and must remain immutable after offboarding.
    }
};
