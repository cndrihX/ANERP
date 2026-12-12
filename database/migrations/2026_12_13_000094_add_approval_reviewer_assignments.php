<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('approval_requests', function (Blueprint $table): void {
            if (!Schema::hasColumn('approval_requests', 'assigned_reviewer_user_id')) {
                $table->foreignId('assigned_reviewer_user_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('approval_requests', 'approval_stage_assignee_user_ids')) {
                $table->jsonb('approval_stage_assignee_user_ids')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('approval_requests', function (Blueprint $table): void {
            if (Schema::hasColumn('approval_requests', 'assigned_reviewer_user_id')) {
                $table->dropConstrainedForeignId('assigned_reviewer_user_id');
            }
            if (Schema::hasColumn('approval_requests', 'approval_stage_assignee_user_ids')) {
                $table->dropColumn('approval_stage_assignee_user_ids');
            }
        });
    }
};
