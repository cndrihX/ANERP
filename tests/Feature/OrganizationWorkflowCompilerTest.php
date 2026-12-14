<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Domain\Organization\OrganizationWorkflowCompiler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OrganizationWorkflowCompilerTest extends TestCase
{
    use RefreshDatabase;

    public function test_reporting_escalation_transfer_and_ordered_approval_edges_compile_to_live_records(): void
    {
        $company = Company::create(['name' => 'Workflow Compiler Company', 'is_active' => true]);
        $actor = User::create(['name' => 'Publisher', 'email' => 'publisher-' . uniqid() . '@example.test', 'password' => 'test-password']);
        $branchId = (int) DB::table('branches')->insertGetId([
            'company_id' => $company->id,
            'code' => 'HQ',
            'name' => 'Headquarters',
            'site_type' => 'headquarters',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $warehouseA = (int) DB::table('warehouses')->insertGetId([
            'company_id' => $company->id, 'branch_id' => $branchId, 'code' => 'WH-A', 'name' => 'Warehouse A',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $warehouseB = (int) DB::table('warehouses')->insertGetId([
            'company_id' => $company->id, 'branch_id' => $branchId, 'code' => 'WH-B', 'name' => 'Warehouse B',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $departmentId = (int) DB::table('company_departments')->insertGetId([
            'company_id' => $company->id, 'code' => 'PAY', 'name' => 'Payroll', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $employeeA = (int) DB::table('employees')->insertGetId([
            'company_id' => $company->id, 'employee_number' => 'EMP-A-' . uniqid(),
            'first_name' => 'Employee', 'last_name' => 'A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $employeeB = (int) DB::table('employees')->insertGetId([
            'company_id' => $company->id, 'employee_number' => 'EMP-B-' . uniqid(),
            'first_name' => 'Employee', 'last_name' => 'B', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['payroll_manager', 'finance_hod'] as $roleCode) {
            DB::table('company_roles')->insert([
                'company_id' => $company->id,
                'role_code' => $roleCode,
                'name' => $roleCode,
                'permissions' => json_encode(['payroll.view']),
                'is_system' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $graph = [
            'schema_version' => 1,
            'nodes' => [
                ['id' => 'company', 'type' => 'company', 'label' => 'Workflow Compiler Company'],
                ['id' => 'hq', 'type' => 'headquarters', 'entity_id' => $branchId, 'label' => 'Headquarters', 'data' => ['code' => 'HQ']],
                ['id' => 'warehouse_a', 'type' => 'warehouse', 'entity_id' => $warehouseA, 'label' => 'Warehouse A', 'data' => ['code' => 'WH-A']],
                ['id' => 'warehouse_b', 'type' => 'warehouse', 'entity_id' => $warehouseB, 'label' => 'Warehouse B', 'data' => ['code' => 'WH-B']],
                ['id' => 'payroll', 'type' => 'department', 'entity_id' => $departmentId, 'label' => 'Payroll', 'data' => ['code' => 'PAY']],
                ['id' => 'employee_a', 'type' => 'employee', 'entity_id' => $employeeA, 'label' => 'Employee A'],
                ['id' => 'employee_b', 'type' => 'employee', 'entity_id' => $employeeB, 'label' => 'Employee B'],
                ['id' => 'payroll_manager', 'type' => 'role', 'label' => 'Payroll Manager', 'data' => ['role_code' => 'payroll_manager']],
                ['id' => 'finance_hod', 'type' => 'role', 'label' => 'Finance HOD', 'data' => ['role_code' => 'finance_hod']],
            ],
            'edges' => [
                ['id' => 'hq-edge', 'source' => 'company', 'target' => 'hq', 'type' => 'CONTAINS'],
                ['id' => 'wh-a-edge', 'source' => 'hq', 'target' => 'warehouse_a', 'type' => 'CONTAINS'],
                ['id' => 'wh-b-edge', 'source' => 'hq', 'target' => 'warehouse_b', 'type' => 'CONTAINS'],
                ['id' => 'reports', 'source' => 'employee_a', 'target' => 'employee_b', 'type' => 'REPORTS_TO'],
                ['id' => 'escalates', 'source' => 'payroll', 'target' => 'payroll_manager', 'type' => 'ESCALATES_TO', 'data' => ['module_key' => 'payroll', 'submodule_key' => 'runs', 'action_key' => 'approve', 'after_minutes' => 60]],
                ['id' => 'transfer', 'source' => 'warehouse_a', 'target' => 'warehouse_b', 'type' => 'TRANSFER_ROUTE', 'data' => ['estimated_days' => 2]],
                ['id' => 'approval-1', 'source' => 'payroll', 'target' => 'payroll_manager', 'type' => 'APPROVAL_ROUTE', 'data' => ['module_key' => 'payroll', 'submodule_key' => 'runs', 'action_key' => 'update', 'stage_order' => 1]],
                ['id' => 'approval-2', 'source' => 'payroll', 'target' => 'finance_hod', 'type' => 'APPROVAL_ROUTE', 'data' => ['module_key' => 'payroll', 'submodule_key' => 'runs', 'action_key' => 'update', 'stage_order' => 2]],
            ],
        ];

        $result = app(OrganizationWorkflowCompiler::class)->compile((int) $company->id, (int) $actor->id, $graph);

        self::assertSame(1, $result['reporting_lines']);
        self::assertSame(1, $result['escalation_routes']);
        self::assertSame(1, $result['transfer_routes']);
        self::assertSame(1, $result['approval_policies']);

        self::assertDatabaseHas('employee_reporting_lines', [
            'company_id' => $company->id,
            'employee_id' => $employeeA,
            'manager_employee_id' => $employeeB,
            'relationship_type' => 'REPORTS_TO',
        ]);
        self::assertDatabaseHas('company_org_escalation_routes', [
            'company_id' => $company->id,
            'source_type' => 'department',
            'source_id' => $departmentId,
            'target_type' => 'role',
            'is_active' => true,
        ]);
        self::assertDatabaseHas('company_branch_transfer_routes', [
            'company_id' => $company->id,
            'source_warehouse_id' => $warehouseA,
            'destination_warehouse_id' => $warehouseB,
            'estimated_days' => 2,
            'is_active' => true,
        ]);

        $policy = DB::table('company_approval_policies')
            ->where('company_id', $company->id)
            ->where('module_key', 'payroll')
            ->where('submodule_key', 'runs')
            ->where('action_key', 'update')
            ->first();
        self::assertNotNull($policy);
        self::assertSame(['payroll_manager', 'finance_hod'], json_decode((string) $policy->approval_stage_role_codes, true));
    }

    public function test_transfer_compiler_rejects_cross_company_or_non_warehouse_endpoints(): void
    {
        $company = Company::create(['name' => 'Transfer Safety Company', 'is_active' => true]);
        $actor = User::create(['name' => 'Publisher', 'email' => 'publisher-' . uniqid() . '@example.test', 'password' => 'test-password']);
        $other = Company::create(['name' => 'Other Company', 'is_active' => true]);
        $foreignWarehouse = (int) DB::table('warehouses')->insertGetId([
            'company_id' => $other->id, 'code' => 'FOREIGN-WH', 'name' => 'Foreign Warehouse',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $localWarehouse = (int) DB::table('warehouses')->insertGetId([
            'company_id' => $company->id, 'code' => 'LOCAL-WH', 'name' => 'Local Warehouse',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $graph = [
            'nodes' => [
                ['id' => 'local', 'type' => 'warehouse', 'entity_id' => $localWarehouse, 'data' => ['code' => 'LOCAL-WH']],
                ['id' => 'foreign', 'type' => 'warehouse', 'entity_id' => $foreignWarehouse, 'data' => ['code' => 'FOREIGN-WH']],
            ],
            'edges' => [['source' => 'local', 'target' => 'foreign', 'type' => 'TRANSFER_ROUTE']],
        ];

        try {
            app(OrganizationWorkflowCompiler::class)->compile((int) $company->id, (int) $actor->id, $graph);
            self::fail('Expected a cross-company warehouse route to be rejected.');
        } catch (\Illuminate\Validation\ValidationException) {
            self::assertDatabaseMissing('company_branch_transfer_routes', [
                'company_id' => $company->id,
                'source_warehouse_id' => $localWarehouse,
                'destination_warehouse_id' => $foreignWarehouse,
            ]);
        }
    }
}
