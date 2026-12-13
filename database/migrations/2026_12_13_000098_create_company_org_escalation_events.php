<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('company_org_escalation_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->constrained('company_org_escalation_routes')->cascadeOnDelete();
            $table->foreignId('approval_request_id')->constrained('approval_requests')->cascadeOnDelete();
            $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('notification_id')->nullable()->constrained('company_notifications')->nullOnDelete();
            $table->string('status', 16)->default('pending');
            $table->timestamp('sent_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
            $table->unique(
                ['company_id', 'route_id', 'approval_request_id', 'recipient_user_id'],
                'company_org_escalation_event_uq'
            );
            $table->index(['company_id', 'status', 'updated_at'], 'company_org_escalation_event_status_idx');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE company_org_escalation_events ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE company_org_escalation_events FORCE ROW LEVEL SECURITY');
            DB::statement("CREATE POLICY anerp_escalation_events_scope ON company_org_escalation_events USING (company_id = NULLIF(current_setting('anerp.company_id', true), '')::bigint) WITH CHECK (company_id = NULLIF(current_setting('anerp.company_id', true), '')::bigint)");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql' && Schema::hasTable('company_org_escalation_events')) {
            DB::statement('DROP POLICY IF EXISTS anerp_escalation_events_scope ON company_org_escalation_events');
            DB::statement('ALTER TABLE company_org_escalation_events NO FORCE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE company_org_escalation_events DISABLE ROW LEVEL SECURITY');
        }
        Schema::dropIfExists('company_org_escalation_events');
    }
};
