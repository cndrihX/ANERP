<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('company_approval_policies', function (Blueprint $table): void {
            if (!Schema::hasColumn('company_approval_policies', 'approval_stage_role_codes')) {
                $table->jsonb('approval_stage_role_codes')->nullable();
            }
        });

        Schema::table('approval_requests', function (Blueprint $table): void {
            if (!Schema::hasColumn('approval_requests', 'approval_stage_role_codes')) {
                $table->jsonb('approval_stage_role_codes')->nullable();
            }
            if (!Schema::hasColumn('approval_requests', 'approval_stage_index')) {
                $table->unsignedSmallInteger('approval_stage_index')->default(0);
            }
            if (!Schema::hasColumn('approval_requests', 'approval_history')) {
                $table->jsonb('approval_history')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('approval_requests', function (Blueprint $table): void {
            foreach (['approval_history', 'approval_stage_index', 'approval_stage_role_codes'] as $column) {
                if (Schema::hasColumn('approval_requests', $column)) $table->dropColumn($column);
            }
        });
        Schema::table('company_approval_policies', function (Blueprint $table): void {
            if (Schema::hasColumn('company_approval_policies', 'approval_stage_role_codes')) {
                $table->dropColumn('approval_stage_role_codes');
            }
        });
    }
};
