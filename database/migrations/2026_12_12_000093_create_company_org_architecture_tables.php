<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('company_org_architectures', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $t->jsonb('draft_graph')->default('{}');
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedBigInteger('published_version_id')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('company_org_architecture_versions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version_number');
            $t->unsignedInteger('schema_version')->default(1);
            $t->jsonb('graph_json');
            $t->jsonb('validation_report')->nullable();
            $t->jsonb('compiler_manifest')->nullable();
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at');
            $t->timestamps();
            $t->unique(['company_id', 'version_number'], 'company_org_arch_version_uq');
            $t->index(['company_id', 'published_at']);
        });


        Schema::table('branches', function (Blueprint $t): void {
            $t->string('site_type', 24)->default('branch');
        });

        Schema::table('company_departments', function (Blueprint $t): void {
            $t->foreignId('parent_id')->nullable()->constrained('company_departments')->nullOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->string('description', 255)->nullable();
            $t->string('node_color', 24)->nullable();
        });

        Schema::create('company_cost_centers', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->string('code', 40);
            $t->string('name', 120);
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'code'], 'company_cost_centers_company_code_uq');
        });

        Schema::create('employee_org_assignments', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $t->foreignId('department_id')->constrained('company_departments')->restrictOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->string('role_code', 80)->nullable();
            $t->string('position_title', 120)->nullable();
            $t->boolean('is_primary')->default(false);
            $t->date('effective_from')->nullable();
            $t->date('effective_until')->nullable();
            $t->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['company_id', 'employee_id', 'is_primary'], 'employee_org_assignments_primary_idx');
            $t->index(['company_id', 'department_id', 'branch_id'], 'employee_org_assignments_scope_idx');
        });

        Schema::create('employee_reporting_lines', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $t->foreignId('manager_employee_id')->constrained('employees')->restrictOnDelete();
            $t->string('relationship_type', 24)->default('REPORTS_TO');
            $t->date('effective_from')->nullable();
            $t->date('effective_until')->nullable();
            $t->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'employee_id', 'manager_employee_id', 'relationship_type'], 'employee_reporting_line_uq');
        });

        Schema::create('company_branch_transfer_routes', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('source_warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $t->foreignId('destination_warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('estimated_days')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'source_warehouse_id', 'destination_warehouse_id'], 'company_branch_transfer_route_uq');
        });

        Schema::create('company_org_approval_limits', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->nullable()->constrained('employees')->cascadeOnDelete();
            $t->foreignId('department_id')->nullable()->constrained('company_departments')->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->string('role_code', 80)->nullable();
            $t->string('module_key', 40);
            $t->string('submodule_key', 60);
            $t->string('action_key', 20);
            $t->char('currency', 3)->default('PGK');
            $t->decimal('amount_limit', 18, 2);
            $t->boolean('is_active')->default(true);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['company_id', 'module_key', 'submodule_key', 'action_key'], 'company_org_approval_limit_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_org_approval_limits');
        Schema::dropIfExists('company_branch_transfer_routes');
        Schema::dropIfExists('employee_reporting_lines');
        Schema::dropIfExists('employee_org_assignments');
        Schema::dropIfExists('company_cost_centers');
        Schema::table('company_departments', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('parent_id');
            $t->dropConstrainedForeignId('branch_id');
            $t->dropColumn(['description', 'node_color']);
        });
        Schema::table('branches', function (Blueprint $t): void { $t->dropColumn('site_type'); });
        Schema::dropIfExists('company_org_architecture_versions');
        Schema::dropIfExists('company_org_architectures');
    }
};
