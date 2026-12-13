<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            // Preserve the same append-only invariant in local/CI SQLite
            // environments. PostgreSQL remains the production enforcement
            // mechanism; this test-driver equivalent prevents UPDATE/DELETE.
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER IF NOT EXISTS anerp_audit_events_no_update
                BEFORE UPDATE ON audit_events
                BEGIN
                    SELECT RAISE(ABORT, 'ANERP audit_events is append-only; UPDATE is prohibited');
                END;

                CREATE TRIGGER IF NOT EXISTS anerp_audit_events_no_delete
                BEFORE DELETE ON audit_events
                BEGIN
                    SELECT RAISE(ABORT, 'ANERP audit_events is append-only; DELETE is prohibited');
                END;
            SQL);
            return;
        }

        if ($driver !== 'pgsql') {
            throw new RuntimeException('ANERP audit-event immutability requires PostgreSQL or SQLite.');
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION anerp_reject_audit_event_mutation()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                RAISE EXCEPTION 'ANERP audit_events is append-only; UPDATE and DELETE are prohibited';
            END;
            $$;

            CREATE TRIGGER anerp_audit_events_no_update
            BEFORE UPDATE ON audit_events
            FOR EACH ROW EXECUTE FUNCTION anerp_reject_audit_event_mutation();

            CREATE TRIGGER anerp_audit_events_no_delete
            BEFORE DELETE ON audit_events
            FOR EACH ROW EXECUTE FUNCTION anerp_reject_audit_event_mutation();
        SQL);
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER IF EXISTS anerp_audit_events_no_update;
                DROP TRIGGER IF EXISTS anerp_audit_events_no_delete;
            SQL);
            return;
        }
        if ($driver !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS anerp_audit_events_no_update ON audit_events;
            DROP TRIGGER IF EXISTS anerp_audit_events_no_delete ON audit_events;
            DROP FUNCTION IF EXISTS anerp_reject_audit_event_mutation();
        SQL);
    }
};
