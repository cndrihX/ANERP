<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('company_approval_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('module_key', 40);
            $table->string('submodule_key', 60);
            $table->string('action_key', 20);
            $table->boolean('approval_required')->default(true);
            $table->jsonb('approver_role_codes');
            $table->jsonb('direct_role_codes');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'module_key', 'submodule_key', 'action_key'], 'company_approval_policy_unique');
            $table->index(['company_id', 'module_key', 'approval_required'], 'company_approval_policy_module_idx');
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('initiator_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('initiator_name', 255);
            $table->string('initiator_email', 255);
            $table->string('initiator_role_code', 80);
            $table->string('module_key', 40);
            $table->string('submodule_key', 60);
            $table->string('action_key', 20);
            $table->string('route_name', 160)->nullable();
            $table->string('request_method', 10);
            $table->text('request_uri');
            $table->text('payload_encrypted');
            $table->jsonb('approver_role_codes');
            $table->string('target_id', 100)->nullable();
            $table->string('status', 24)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_note')->nullable();
            $table->text('execution_error')->nullable();
            $table->text('before_snapshot_encrypted')->nullable();
            $table->text('after_snapshot_encrypted')->nullable();
            $table->boolean('reversal_available')->default(false);
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status', 'created_at'], 'approval_requests_company_status_idx');
            $table->index(['company_id', 'module_key', 'submodule_key', 'created_at'], 'approval_requests_scope_idx');
            $table->index(['company_id', 'initiator_user_id', 'created_at'], 'approval_requests_initiator_idx');
        });

        Schema::create('company_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 80);
            $table->string('title', 180);
            $table->text('message');
            $table->jsonb('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'user_id', 'read_at', 'created_at'], 'company_notifications_inbox_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_notifications');
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('company_approval_policies');
    }
};
