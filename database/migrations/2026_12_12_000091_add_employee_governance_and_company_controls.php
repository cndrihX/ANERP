<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {\n            if (!Schema::hasColumn('products', 'fee')) {\n                $table->decimal('fee', 18, 4)->default(0);\n            }\n        });\n\n        Schema::table('employees', function (Blueprint $table): void {
            if (!Schema::hasColumn('employees', 'custom_fields')) {
                $table->jsonb('custom_fields')->nullable();
            }
        });

        Schema::create('company_departments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'code'], 'company_departments_company_code_uq');
            $table->unique(['company_id', 'name'], 'company_departments_company_name_uq');
        });

        Schema::create('company_custom_field_definitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('scope_type', 32); // employee or department
            $table->string('scope_key', 80);  // employees or department code
            $table->string('field_key', 64);
            $table->string('label', 120);
            $table->string('data_type', 24)->default('text');
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'scope_type', 'scope_key', 'field_key'], 'company_custom_fields_scope_key_uq');
        });

        Schema::create('company_customization_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('scope_type', 32);
            $table->string('scope_key', 80);
            $table->string('change_type', 24); // add, rename, update, deactivate
            $table->string('field_key', 64)->nullable();
            $table->string('new_field_key', 64)->nullable();
            $table->string('label', 120)->nullable();
            $table->string('data_type', 24)->nullable();
            $table->boolean('is_required')->default(false);
            $table->string('status', 24)->default('pending');
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status', 'scope_type'], 'company_customization_pending_idx');
        });

        Schema::create('company_record_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type', 64);
            $table->unsignedBigInteger('entity_id');
            $table->string('disk', 32)->default('local');
            $table->string('storage_path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'entity_type', 'entity_id'], 'company_record_attachments_entity_idx');
        });

        Schema::create('company_printers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('hostname', 253);
            $table->ipAddress('ip_address');
            $table->ipAddress('gateway')->nullable();
            $table->ipAddress('dns_primary')->nullable();
            $table->ipAddress('dns_secondary')->nullable();
            $table->string('subnet_mask', 45)->nullable();
            $table->unsignedSmallInteger('port')->default(9100);
            $table->string('protocol', 16)->default('ipp');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'name'], 'company_printers_company_name_uq');
            $table->index(['company_id', 'is_active'], 'company_printers_active_idx');
        });

        Schema::create('company_user_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('session_id', 160);
            $table->timestamp('last_activity')->useCurrent();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'user_id', 'session_id'], 'company_user_sessions_unique');
            $table->index(['company_id', 'user_id', 'revoked_at', 'last_activity'], 'company_user_sessions_active_idx');
        });

        Schema::create('company_user_session_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('max_sessions')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'user_id'], 'company_user_session_policy_uq');
        });

        Schema::create('company_product_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('change_type', 24)->default('catalogue');
            $table->string('old_sku', 80)->nullable();
            $table->string('new_sku', 80)->nullable();
            $table->decimal('old_selling_price', 18, 4)->nullable();
            $table->decimal('new_selling_price', 18, 4)->nullable();
            $table->decimal('old_fee', 18, 4)->nullable();
            $table->decimal('new_fee', 18, 4)->nullable();
            $table->string('status', 24)->default('pending');
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status', 'created_at'], 'company_product_change_pending_idx');
        });

        Schema::create('company_employee_deletion_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reassigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('pending_admin');
            $table->string('backup_filename', 255)->nullable();
            $table->char('backup_sha256', 64)->nullable();
            $table->jsonb('backup_record_counts')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status', 'created_at'], 'company_employee_deletion_pending_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_employee_deletion_requests');
        Schema::dropIfExists('company_product_change_requests');
        Schema::dropIfExists('company_user_session_policies');
        Schema::dropIfExists('company_user_sessions');
        Schema::dropIfExists('company_printers');
        Schema::dropIfExists('company_record_attachments');
        Schema::dropIfExists('company_customization_requests');
        Schema::dropIfExists('company_custom_field_definitions');
        Schema::dropIfExists('company_departments');
        if (Schema::hasColumn('employees', 'custom_fields')) {
            Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('custom_fields'));
        }
    }
};
