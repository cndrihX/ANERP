<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('company_roles', function (Blueprint $table): void {
            if (!Schema::hasColumn('company_roles', 'department_code')) {
                $table->string('department_code', 40)->nullable()->after('role_code')->index();
            }
        });
        Schema::table('employees', function (Blueprint $table): void {
            if (!Schema::hasColumn('employees', 'department_code')) {
                $table->string('department_code', 40)->nullable()->after('department')->index();
            }
            if (!Schema::hasColumn('employees', 'company_role_code')) {
                $table->string('company_role_code', 80)->nullable()->after('department_code')->index();
            }
        });
        Schema::table('company_approval_policies', function (Blueprint $table): void {
            if (!Schema::hasColumn('company_approval_policies', 'approver_user_ids')) {
                $table->jsonb('approver_user_ids')->nullable();
            }
            if (!Schema::hasColumn('company_approval_policies', 'approval_stage_user_ids')) {
                $table->jsonb('approval_stage_user_ids')->nullable();
            }
        });
        Schema::table('approval_requests', function (Blueprint $table): void {
            if (!Schema::hasColumn('approval_requests', 'approver_user_ids')) {
                $table->jsonb('approver_user_ids')->nullable();
            }
            if (!Schema::hasColumn('approval_requests', 'approval_stage_user_ids')) {
                $table->jsonb('approval_stage_user_ids')->nullable();
            }
        });

        // Backfill role ownership without changing any existing permission grants.
        DB::statement(<<<'SQL'
            UPDATE company_roles SET department_code = CASE
              WHEN role_code IN ('finance_hod','finance_manager_gl','finance_manager_ap','finance_manager_ar','finance_manager','accountant','cost_controller','payroll_hod','payroll_manager','payroll_staff') THEN 'finance'
              WHEN role_code IN ('hr_hod','hr_manager','hr_staff','hr_payroll_hod') THEN 'hr'
              WHEN role_code IN ('sales_rsm','sales_manager','sales_staff','sales_cashier','sales_approver') THEN 'sales'
              WHEN role_code IN ('procurement_hod','procurement_manager','procurement_approver','purchasing_staff') THEN 'procurement'
              WHEN role_code IN ('it_manager','it_hod','it_staff') THEN 'it'
              WHEN role_code IN ('audit_hod','audit_manager','audit_staff') THEN 'audit'
              WHEN role_code IN ('merchandising_hod','merchandising_manager','merchandising_staff','marketing_hod','marketing_manager','marketing_staff') THEN 'marketing'
              WHEN role_code IN ('retail_hod','retail_manager','retail_staff') THEN 'retail'
              WHEN role_code IN ('warehouse_hod','warehouse_manager','warehouse_staff','dispatch_staff','receiving_staff','inventory_manager','logistics_hod','logistics_manager','logistics_staff') THEN 'logistics'
              ELSE department_code
            END
            WHERE department_code IS NULL
        SQL);

        DB::statement(<<<'SQL'
            UPDATE employees e
               SET company_role_code = cu.role_code
              FROM company_user cu
             WHERE cu.company_id = e.company_id
               AND cu.user_id = e.user_id
               AND e.company_role_code IS NULL
        SQL);
        DB::statement(<<<'SQL'
            UPDATE employees
               SET department_code = CASE
                 WHEN lower(trim(coalesce(department,''))) IN ('finance','payroll','finance & accounting','finance and accounting') THEN 'finance'
                 WHEN lower(trim(coalesce(department,''))) IN ('hr','human resources','people & culture') THEN 'hr'
                 WHEN lower(trim(coalesce(department,''))) IN ('sales','sales & retail') THEN 'sales'
                 WHEN lower(trim(coalesce(department,''))) IN ('procurement','purchasing') THEN 'procurement'
                 WHEN lower(trim(coalesce(department,''))) IN ('it','information technology','technology') THEN 'it'
                 WHEN lower(trim(coalesce(department,''))) IN ('audit','audit & investigations') THEN 'audit'
                 WHEN lower(trim(coalesce(department,''))) IN ('marketing','merchandising') THEN 'marketing'
                 WHEN lower(trim(coalesce(department,''))) IN ('retail','store operations') THEN 'retail'
                 WHEN lower(trim(coalesce(department,''))) IN ('logistics','logistics & warehouse','warehouse','inventory') THEN 'logistics'
                 ELSE department_code
               END
             WHERE department_code IS NULL
        SQL);
        DB::table('employees')->where('department_code', 'finance')
            ->whereRaw("lower(trim(coalesce(department,''))) = 'payroll'")
            ->update(['department' => 'Finance']);
    }

    public function down(): void
    {
        Schema::table('approval_requests', function (Blueprint $table): void {
            foreach (['approval_stage_user_ids','approver_user_ids'] as $column) {
                if (Schema::hasColumn('approval_requests', $column)) $table->dropColumn($column);
            }
        });
        Schema::table('company_approval_policies', function (Blueprint $table): void {
            foreach (['approval_stage_user_ids','approver_user_ids'] as $column) {
                if (Schema::hasColumn('company_approval_policies', $column)) $table->dropColumn($column);
            }
        });
        Schema::table('employees', function (Blueprint $table): void {
            foreach (['company_role_code','department_code'] as $column) {
                if (Schema::hasColumn('employees', $column)) $table->dropColumn($column);
            }
        });
        Schema::table('company_roles', function (Blueprint $table): void {
            if (Schema::hasColumn('company_roles', 'department_code')) $table->dropColumn('department_code');
        });
    }
};
