<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('company_user_roles')) {
            Schema::create('company_user_roles', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('role_code', 80);
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->boolean('is_primary')->default(false);
                $table->boolean('is_active')->default(true);
                $table->boolean('org_graph_managed')->default(false);
                $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['company_id', 'user_id', 'role_code'], 'company_user_roles_membership_role_uq');
                $table->index(['company_id', 'user_id', 'is_active'], 'company_user_roles_active_idx');
                $table->index(['company_id', 'branch_id', 'role_code'], 'company_user_roles_scope_idx');
            });
        }

        // Backfill the legacy membership role as the primary role. Existing
        // CompanyAuthorizer and CompanyRoleService callers keep their fallback.
        if (Schema::hasTable('company_user')) {
            foreach (DB::table('company_user')->where('is_active', true)->get() as $membership) {
                DB::table('company_user_roles')->insertOrIgnore([
                    'company_id' => $membership->company_id,
                    'user_id' => $membership->user_id,
                    'role_code' => $membership->role_code,
                    'branch_id' => $membership->branch_id,
                    'is_primary' => true,
                    'is_active' => true,
                    'created_at' => $membership->created_at ?? now(),
                    'updated_at' => $membership->updated_at ?? now(),
                ]);
            }
        }

        if (Schema::hasTable('company_user_roles') && !Schema::hasColumn('company_user_roles', 'org_graph_managed')) {
            Schema::table('company_user_roles', function (Blueprint $table): void {
                $table->boolean('org_graph_managed')->default(false);
            });
        }

        if (Schema::hasTable('employee_org_assignments') && !Schema::hasColumn('employee_org_assignments', 'org_graph_managed')) {
            Schema::table('employee_org_assignments', function (Blueprint $table): void {
                $table->boolean('org_graph_managed')->default(false);
            });
        }

        if (Schema::hasTable('company_user_permissions') && !Schema::hasColumn('company_user_permissions', 'org_graph_managed')) {
            Schema::table('company_user_permissions', function (Blueprint $table): void {
                $table->boolean('org_graph_managed')->default(false);
            });
        }

        if (Schema::hasTable('company_org_approval_limits') && !Schema::hasColumn('company_org_approval_limits', 'org_graph_managed')) {
            Schema::table('company_org_approval_limits', function (Blueprint $table): void {
                $table->boolean('org_graph_managed')->default(false);
            });
        }

        if (!Schema::hasTable('company_org_escalation_routes')) {
            Schema::create('company_org_escalation_routes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->string('source_type', 24);
                $table->unsignedBigInteger('source_id');
                $table->string('target_type', 24);
                $table->unsignedBigInteger('target_id');
                $table->string('module_key', 40)->nullable();
                $table->string('submodule_key', 60)->nullable();
                $table->string('action_key', 20)->nullable();
                $table->unsignedSmallInteger('after_minutes')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(
                    ['company_id', 'source_type', 'source_id', 'target_type', 'target_id', 'module_key', 'submodule_key', 'action_key'],
                    'company_org_escalation_route_uq'
                );
                $table->index(['company_id', 'source_type', 'source_id', 'is_active'], 'company_org_escalation_source_idx');
            });
        }

        if (Schema::hasTable('company_approval_policies') && !Schema::hasColumn('company_approval_policies', 'org_graph_managed')) {
            Schema::table('company_approval_policies', function (Blueprint $table): void {
                $table->boolean('org_graph_managed')->default(false);
            });
        }

        $this->enablePostgresTenantPolicies();
    }

    private function enablePostgresTenantPolicies(): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        // Company and membership bootstrap tables receive dedicated user-aware
        // policies after ordinary tenant tables have been protected.
        $excluded = ['companies', 'company_user'];
        $tables = DB::select("SELECT tablename FROM pg_tables WHERE schemaname = current_schema()");
        foreach ($tables as $row) {
            $table = (string) $row->tablename;
            if (in_array($table, $excluded, true) || !Schema::hasColumn($table, 'company_id')) {
                continue;
            }

            $columns = Schema::getColumnListing($table);
            $grammar = $connection->getQueryGrammar();
            $wrappedTable = $grammar->wrapTable($table);
            $companyColumn = $grammar->wrap('company_id');
            $companySetting = "NULLIF(current_setting('anerp.company_id', true), '')::bigint";
            $using = "{$companyColumn} = {$companySetting}";
            if (in_array('branch_id', $columns, true)) {
                $branchColumn = $grammar->wrap('branch_id');
                $branchSetting = "NULLIF(current_setting('anerp.branch_id', true), '')::bigint";
                $using .= " AND ({$branchColumn} IS NULL OR {$branchSetting} IS NULL OR {$branchColumn} = {$branchSetting})";
            }

            $policy = 'anerp_scope_' . substr(hash('sha256', $table), 0, 12);
            DB::statement("ALTER TABLE {$wrappedTable} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$wrappedTable} FORCE ROW LEVEL SECURITY");
            $wrappedPolicy = $grammar->wrap($policy);
            DB::statement("DROP POLICY IF EXISTS {$wrappedPolicy} ON {$wrappedTable}");
            DB::statement("CREATE POLICY {$wrappedPolicy} ON {$wrappedTable} USING ({$using}) WITH CHECK ({$using})");
        }

        $this->enableCompanyBootstrapPolicies($connection);
    }

    private function enableCompanyBootstrapPolicies($connection): void
    {
        $grammar = $connection->getQueryGrammar();
        $userSetting = "NULLIF(current_setting('anerp.user_id', true), '')::bigint";
        $companySetting = "NULLIF(current_setting('anerp.company_id', true), '')::bigint";
        $branchSetting = "NULLIF(current_setting('anerp.branch_id', true), '')::bigint";

        if (Schema::hasTable('company_user')) {
            $table = $grammar->wrapTable('company_user');
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            foreach (['anerp_company_user_self_select', 'anerp_company_user_active_scope'] as $name) {
                $wrapped = $grammar->wrap($name);
                DB::statement("DROP POLICY IF EXISTS {$wrapped} ON {$table}");
            }

            $selfSelect = "user_id = {$userSetting}";
            DB::statement("CREATE POLICY ".$grammar->wrap('anerp_company_user_self_select')." ON {$table} FOR SELECT USING ({$selfSelect})");

            $activeScope = "company_id = {$companySetting} AND (branch_id IS NULL OR {$branchSetting} IS NULL OR branch_id = {$branchSetting})";
            DB::statement("CREATE POLICY ".$grammar->wrap('anerp_company_user_active_scope')." ON {$table} FOR ALL USING ({$activeScope}) WITH CHECK ({$activeScope})");
        }

        if (Schema::hasTable('companies')) {
            $table = $grammar->wrapTable('companies');
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            foreach (['anerp_companies_member_select', 'anerp_companies_active_scope'] as $name) {
                $wrapped = $grammar->wrap($name);
                DB::statement("DROP POLICY IF EXISTS {$wrapped} ON {$table}");
            }

            $memberSelect = "id = {$companySetting} OR EXISTS (SELECT 1 FROM company_user cu WHERE cu.company_id = companies.id AND cu.user_id = {$userSetting} AND cu.is_active = true)";
            DB::statement("CREATE POLICY ".$grammar->wrap('anerp_companies_member_select')." ON {$table} FOR SELECT USING ({$memberSelect})");

            $activeScope = "id = {$companySetting}";
            DB::statement("CREATE POLICY ".$grammar->wrap('anerp_companies_active_scope')." ON {$table} FOR ALL USING ({$activeScope}) WITH CHECK ({$activeScope})");
        }
    }

    public function down(): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() === 'pgsql') {
            $tables = DB::select("SELECT tablename FROM pg_tables WHERE schemaname = current_schema()");
            foreach ($tables as $row) {
                $table = (string) $row->tablename;
                if (!Schema::hasColumn($table, 'company_id')) {
                    continue;
                }
                $grammar = $connection->getQueryGrammar();
                $wrappedTable = $grammar->wrapTable($table);
                $policy = 'anerp_scope_' . substr(hash('sha256', $table), 0, 12);
                $wrappedPolicy = $grammar->wrap($policy);
                DB::statement("DROP POLICY IF EXISTS {$wrappedPolicy} ON {$wrappedTable}");
                DB::statement("ALTER TABLE {$wrappedTable} NO FORCE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$wrappedTable} DISABLE ROW LEVEL SECURITY");
            }
        }

        if (Schema::hasColumn('company_approval_policies', 'org_graph_managed')) {
            Schema::table('company_approval_policies', function (Blueprint $table): void {
                $table->dropColumn('org_graph_managed');
            });
        }

        foreach ([
            ['company_user_roles', 'org_graph_managed'],
            ['employee_org_assignments', 'org_graph_managed'],
            ['company_user_permissions', 'org_graph_managed'],
            ['company_org_approval_limits', 'org_graph_managed'],
        ] as [$tableName, $columnName]) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, $columnName)) {
                Schema::table($tableName, function (Blueprint $table) use ($columnName): void {
                    $table->dropColumn($columnName);
                });
            }
        }

        if (Schema::hasTable('company_user')) {
            $table = $connection->getQueryGrammar()->wrapTable('company_user');
            foreach (['anerp_company_user_self_select', 'anerp_company_user_active_scope'] as $name) {
                $wrapped = $connection->getQueryGrammar()->wrap($name);
                DB::statement("DROP POLICY IF EXISTS {$wrapped} ON {$table}");
            }
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
        if (Schema::hasTable('companies')) {
            $table = $connection->getQueryGrammar()->wrapTable('companies');
            foreach (['anerp_companies_member_select', 'anerp_companies_active_scope'] as $name) {
                $wrapped = $connection->getQueryGrammar()->wrap($name);
                DB::statement("DROP POLICY IF EXISTS {$wrapped} ON {$table}");
            }
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }

        Schema::dropIfExists('company_org_escalation_routes');
        Schema::dropIfExists('company_user_roles');
    }
};
