<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('approval_requests', function (Blueprint $table): void {
            $table->timestamp('initiator_mfa_verified_at')->nullable();
        });

        // Before this column existed, approval requests could be inserted only
        // after the protected ERP group had already passed EnsureMfaVerified.
        // Preserve that evidence for existing requests whose account had MFA.
        DB::statement(
            'UPDATE approval_requests SET initiator_mfa_verified_at = created_at '
            . 'WHERE initiator_mfa_verified_at IS NULL AND initiator_user_id IN '
            . '(SELECT id FROM users WHERE mfa_enabled_at IS NOT NULL)'
        );
    }

    public function down(): void
    {
        Schema::table('approval_requests', function (Blueprint $table): void {
            $table->dropColumn('initiator_mfa_verified_at');
        });
    }
};
