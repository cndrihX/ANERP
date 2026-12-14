<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\OrganizationArchitectureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OrganizationArchitectureCompilerTest extends TestCase
{
    use RefreshDatabase;

    public function test_compiler_resolves_department_parent_before_child_and_assigns_role_membership_and_secondary_department(): void
    {
        $company = Company::create(['name'=>'Org compiler test','is_active'=>true]);
        $branchId = (int) DB::table('branches')->insertGetId([
            'company_id'=>$company->id,'code'=>'HQ','name'=>'Head Office','is_active'=>true,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $owner = User::create(['name'=>'Org Owner','email'=>'org-owner-'.uniqid().'@example.test','password'=>'test-password']);
        $owner->companies()->attach($company->id,['role_code'=>'owner','branch_id'=>$branchId,'is_active'=>true]);

        $member = User::create(['name'=>'Warehouse Employee','email'=>'warehouse-'.uniqid().'@example.test','password'=>'test-password']);
        $member->companies()->attach($company->id,['role_code'=>'viewer','branch_id'=>$branchId,'is_active'=>true]);
        $employeeId = (int) DB::table('employees')->insertGetId([
            'company_id'=>$company->id,'user_id'=>$member->id,'branch_id'=>$branchId,
            'employee_number'=>'ORG-'.uniqid(),'first_name'=>'Warehouse','last_name'=>'Employee',
            'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);

        $service = app(OrganizationArchitectureService::class);
        $state = $service->load((int)$company->id);
        $graph = [
            'schema_version'=>1,
            'nodes'=>[
                ['id'=>'company','type'=>'company','label'=>'Org compiler test'],
                ['id'=>'child','type'=>'sub_department','label'=>'Accounts Payable','data'=>['code'=>'FIN-AP','name'=>'Accounts Payable','branch_id'=>$branchId]],
                ['id'=>'parent','type'=>'department','label'=>'Finance','data'=>['code'=>'FIN','name'=>'Finance','branch_id'=>$branchId]],
                ['id'=>'employee','type'=>'employee','entity_id'=>$employeeId,'label'=>'Warehouse Employee','data'=>['branch_id'=>$branchId]],
                ['id'=>'role','type'=>'role','label'=>'Stock Viewer','data'=>['role_code'=>'custom_stock_viewer','name'=>'Stock Viewer','permissions'=>['inventory.view']]],
                ['id'=>'user','type'=>'user','entity_id'=>$member->id,'label'=>'Warehouse User','data'=>['permissions'=>['reports.view']]],
                ['id'=>'secondary','type'=>'department','label'=>'Logistics','data'=>['code'=>'LOG','name'=>'Logistics','branch_id'=>$branchId]],
            ],
            'edges'=>[
                ['source'=>'company','target'=>'parent','type'=>'CONTAINS'],
                ['source'=>'parent','target'=>'child','type'=>'CONTAINS'],
                ['source'=>'employee','target'=>'child','type'=>'ASSIGNED_TO','data'=>['is_primary'=>true]],
                ['source'=>'employee','target'=>'secondary','type'=>'ASSIGNED_TO','data'=>['is_primary'=>false]],
                ['source'=>'employee','target'=>'role','type'=>'ASSIGNED_TO'],
                ['source'=>'employee','target'=>'user','type'=>'ASSIGNED_TO'],
            ],
        ];

        $graph = $this->withCompanyHeadquarters($graph, $branchId);
        $published = $service->publish((int)$company->id,(int)$owner->id,(int)$state['revision'],$graph);

        $parentId = DB::table('company_departments')->where('company_id',$company->id)->where('code','FIN')->value('id');
        $childId = DB::table('company_departments')->where('company_id',$company->id)->where('code','FIN-AP')->value('id');
        self::assertNotNull($parentId);
        self::assertNotNull($childId);
        self::assertSame((int)$parentId,(int)DB::table('company_departments')->where('id',$childId)->value('parent_id'));
        self::assertDatabaseHas('employee_org_assignments',['company_id'=>$company->id,'employee_id'=>$employeeId,'department_id'=>$childId,'is_primary'=>true]);
        self::assertDatabaseHas('employee_org_assignments',['company_id'=>$company->id,'employee_id'=>$employeeId,'department_id'=>DB::table('company_departments')->where('code','LOG')->value('id'),'is_primary'=>false]);
        self::assertDatabaseHas('company_roles',['company_id'=>$company->id,'role_code'=>'custom_stock_viewer']);
        self::assertDatabaseHas('company_user',['company_id'=>$company->id,'user_id'=>$member->id,'role_code'=>'custom_stock_viewer','branch_id'=>$branchId]);
        self::assertDatabaseHas('company_user_permissions',['company_id'=>$company->id,'user_id'=>$member->id,'permission_code'=>'reports.view','effect'=>'allow']);
        self::assertNotEmpty($published['manifest']['updated']);

        // A role removal must deactivate only the graph-managed mapping. The
        // explicit user grant list is authoritative and stale managed allows
        // are converted to deny rows rather than deleted.
        DB::table('company_roles')->updateOrInsert(
            ['company_id' => $company->id, 'role_code' => 'viewer'],
            ['name' => 'Viewer', 'permissions' => json_encode(['inventory.view']), 'is_system' => false,
                'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
        );
        DB::table('company_user_roles')->updateOrInsert(
            ['company_id' => $company->id, 'user_id' => $member->id, 'role_code' => 'viewer'],
            ['branch_id' => $branchId, 'is_primary' => true, 'is_active' => true,
                'org_graph_managed' => false, 'assigned_by' => $owner->id,
                'created_at' => now(), 'updated_at' => now()]
        );
        DB::table('company_user_roles')->where('company_id', $company->id)
            ->where('user_id', $member->id)->where('role_code', 'custom_stock_viewer')
            ->update(['is_primary' => false]);
        DB::table('company_user')->where('company_id', $company->id)->where('user_id', $member->id)
            ->update(['role_code' => 'custom_stock_viewer']);

        $nextState = $service->load((int) $company->id);
        $nextGraph = $graph;
        foreach ($nextGraph['nodes'] as &$node) {
            if (($node['type'] ?? '') === 'employee' && (int) ($node['entity_id'] ?? 0) === $employeeId) {
                $node['data']['role_removals'] = ['custom_stock_viewer'];
            }
            if (($node['type'] ?? '') === 'user' && (int) ($node['entity_id'] ?? 0) === (int) $member->id) {
                $node['data']['permissions'] = [];
                $node['data']['permission_removals'] = ['reports.view'];
            }
        }
        unset($node);
        // Remove the assignment edge as well as declaring the explicit role
        // removal. A graph must not request both operations in one publish.
        $nextGraph['edges'] = array_values(array_filter(
            $nextGraph['edges'],
            static fn (array $edge): bool => !(
                ($edge['source'] ?? null) === 'employee'
                && ($edge['target'] ?? null) === 'role'
                && ($edge['type'] ?? null) === 'ASSIGNED_TO'
            )
        ));
        $service->publish((int) $company->id, (int) $owner->id, (int) $nextState['revision'], $nextGraph);

        $this->assertDatabaseHas('company_user_roles', [
            'company_id' => $company->id,
            'user_id' => $member->id,
            'role_code' => 'custom_stock_viewer',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('company_user_permissions', [
            'company_id' => $company->id,
            'user_id' => $member->id,
            'permission_code' => 'reports.view',
            'effect' => 'deny',
            'org_graph_managed' => true,
        ]);
    }

    public function test_compiler_rejects_cross_company_warehouse_and_cost_centre_branch_scopes(): void
    {
        $company = Company::create(['name'=>'Active org company','is_active'=>true]);
        $otherCompany = Company::create(['name'=>'Other org company','is_active'=>true]);
        $foreignBranchId = (int) DB::table('branches')->insertGetId([
            'company_id'=>$otherCompany->id,'code'=>'FOREIGN','name'=>'Foreign Branch','is_active'=>true,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $owner = User::create(['name'=>'Org Owner','email'=>'org-owner-'.uniqid().'@example.test','password'=>'test-password']);
        $owner->companies()->attach($company->id,['role_code'=>'owner','is_active'=>true]);
        $service = app(OrganizationArchitectureService::class);
        $state = $service->load((int)$company->id);

        $graph = [
            'schema_version'=>1,
            'nodes'=>[
                ['id'=>'company','type'=>'company','label'=>'Active org company'],
                ['id'=>'warehouse','type'=>'warehouse','label'=>'Foreign Warehouse','data'=>['code'=>'WH-X','name'=>'Foreign Warehouse','branch_id'=>$foreignBranchId]],
            ],
            'edges'=>[['source'=>'company','target'=>'warehouse','type'=>'CONTAINS']],
        ];
        $graph = $this->withCompanyHeadquarters($graph);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->publish((int)$company->id,(int)$owner->id,(int)$state['revision'],$graph);
    }

    public function test_non_delegable_role_permissions_are_rejected_without_membership_escalation(): void
    {
        $company = Company::create(['name'=>'Delegation test','is_active'=>true]);
        $owner = User::create(['name'=>'IT Manager','email'=>'it-manager-'.uniqid().'@example.test','password'=>'test-password']);
        $owner->companies()->attach($company->id,['role_code'=>'it_manager','is_active'=>true]);
        $target = User::create(['name'=>'Employee','email'=>'employee-'.uniqid().'@example.test','password'=>'test-password']);
        $employeeId = (int) DB::table('employees')->insertGetId([
            'company_id'=>$company->id,'user_id'=>$target->id,'employee_number'=>'IT-'.uniqid(),
            'first_name'=>'Test','last_name'=>'Employee','status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $service = app(OrganizationArchitectureService::class);
        $state = $service->load((int)$company->id);
        $graph = [
            'schema_version'=>1,
            'nodes'=>[
                ['id'=>'employee','type'=>'employee','entity_id'=>$employeeId,'label'=>'Employee'],
                ['id'=>'role','type'=>'role','label'=>'Payroll Approver','data'=>['role_code'=>'custom_payroll_approver','permissions'=>['payroll.approve','payroll.view']]],
            ],
            'edges'=>[['source'=>'employee','target'=>'role','type'=>'ASSIGNED_TO']],
        ];
        try {
            $graph = $this->withCompanyHeadquarters($graph);
            $service->publish((int)$company->id,(int)$owner->id,(int)$state['revision'],$graph);
            self::fail('Expected a role delegation rejection.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertDatabaseMissing('company_user',['company_id'=>$company->id,'user_id'=>$target->id]);
        }
    }

    public function test_compiler_rejects_cross_company_cost_centre_branch_scope(): void
    {
        $company = Company::create(['name'=>'Cost centre company','is_active'=>true]);
        $otherCompany = Company::create(['name'=>'Foreign cost centre company','is_active'=>true]);
        $foreignBranchId = (int) DB::table('branches')->insertGetId([
            'company_id'=>$otherCompany->id,'code'=>'FOREIGN-CC','name'=>'Foreign Cost Centre Branch','is_active'=>true,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $owner = User::create(['name'=>'Org Owner','email'=>'cc-owner-'.uniqid().'@example.test','password'=>'test-password']);
        $owner->companies()->attach($company->id,['role_code'=>'owner','is_active'=>true]);
        $service = app(OrganizationArchitectureService::class);
        $state = $service->load((int)$company->id);
        $graph = [
            'schema_version'=>1,
            'nodes'=>[
                ['id'=>'company','type'=>'company','label'=>'Cost centre company'],
                ['id'=>'cc','type'=>'cost_center','label'=>'Foreign cost centre','data'=>['code'=>'CC-X','name'=>'Foreign cost centre','branch_id'=>$foreignBranchId]],
            ],
            'edges'=>[['source'=>'company','target'=>'cc','type'=>'CONTAINS']],
        ];
        $graph = $this->withCompanyHeadquarters($graph);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->publish((int)$company->id,(int)$owner->id,(int)$state['revision'],$graph);
    }

    public function test_user_permission_override_cannot_grant_protected_approval_permissions(): void
    {
        $company = Company::create(['name'=>'Protected override company','is_active'=>true]);
        $owner = User::create(['name'=>'Owner','email'=>'protected-owner-'.uniqid().'@example.test','password'=>'test-password']);
        $owner->companies()->attach($company->id,['role_code'=>'owner','is_active'=>true]);
        $member = User::create(['name'=>'Member','email'=>'protected-member-'.uniqid().'@example.test','password'=>'test-password']);
        $member->companies()->attach($company->id,['role_code'=>'viewer','is_active'=>true]);
        $service = app(OrganizationArchitectureService::class);
        $state = $service->load((int)$company->id);
        $graph = [
            'schema_version'=>1,
            'nodes'=>[
                ['id'=>'user','type'=>'user','entity_id'=>$member->id,'label'=>'Member','data'=>['permissions'=>['payroll.approve']]],
            ],
            'edges'=>[],
        ];
        try {
            $graph = $this->withCompanyHeadquarters($graph);
            $service->publish((int)$company->id,(int)$owner->id,(int)$state['revision'],$graph);
            self::fail('Expected protected permission override to be rejected.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertDatabaseMissing('company_user_permissions',[
                'company_id'=>$company->id,'user_id'=>$member->id,'permission_code'=>'payroll.approve',
            ]);
        }
    }

    public function test_compiles_approval_route_edges_into_manifest_and_limits_and_supports_reverse_diff_and_restore(): void
    {
        $company = Company::create(['name' => 'Route Restore Co', 'is_active' => true]);
        $owner = User::create([
            'name' => 'Route Owner',
            'email' => 'route-owner-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $owner->companies()->attach($company->id, ['role_code' => 'owner', 'is_active' => true]);

        $service = app(OrganizationArchitectureService::class);
        $initial = $service->load((int) $company->id);

        $graphV1 = [
            'schema_version' => 1,
            'nodes' => [
                ['id' => 'company', 'type' => 'company', 'label' => 'Route Restore Co'],
                ['id' => 'dept_ops', 'type' => 'department', 'label' => 'Operations', 'data' => ['code' => 'OPS', 'name' => 'Operations']],
                ['id' => 'role_mgr', 'type' => 'role', 'label' => 'Ops Manager', 'data' => ['role_code' => 'ops_manager', 'permissions' => ['reports.view']]],
                ['id' => 'role_dir', 'type' => 'role', 'label' => 'Ops Director', 'data' => ['role_code' => 'ops_director', 'permissions' => ['reports.view']]],
            ],
            'edges' => [
                ['source' => 'company', 'target' => 'dept_ops', 'type' => 'CONTAINS'],
                [
                    'id' => 'route-1',
                    'source' => 'role_mgr',
                    'target' => 'role_dir',
                    'type' => 'APPROVAL_ROUTE',
                    'data' => [
                        'module_key' => 'purchasing',
                        'submodule_key' => 'orders',
                        'action_key' => 'approve',
                        'currency' => 'PGK',
                        'amount_limit' => 5000,
                    ],
                ],
            ],
        ];

        $graphV1 = $this->withCompanyHeadquarters($graphV1);
        $v1 = $service->publish((int) $company->id, (int) $owner->id, (int) $initial['revision'], $graphV1);
        $routeEntries = array_values(array_filter(
            $v1['manifest']['updated'] ?? [],
            static fn (array $item): bool => ($item['type'] ?? '') === 'approval_route'
        ));
        self::assertNotEmpty($routeEntries);
        $this->assertDatabaseHas('company_org_approval_limits', [
            'company_id' => $company->id,
            'role_code' => 'ops_manager',
            'module_key' => 'purchasing',
            'submodule_key' => 'orders',
            'action_key' => 'approve',
            'currency' => 'PGK',
        ]);

        $current = $service->load((int) $company->id);
        $graphV2 = $graphV1;
        $graphV2['nodes'][] = ['id' => 'dept_fin', 'type' => 'department', 'label' => 'Finance', 'data' => ['code' => 'FIN', 'name' => 'Finance']];
        $graphV2['edges'][] = ['source' => 'company', 'target' => 'dept_fin', 'type' => 'CONTAINS'];
        $v2 = $service->publish((int) $company->id, (int) $owner->id, (int) $current['revision'], $graphV2);

        $diff = $service->reverseDiff((int) $company->id, (int) $v1['version_id'], (int) $v2['version_id']);
        self::assertSame((int) $v1['version_id'], $diff['to_version_id']);

        $restorePreview = $service->previewRestore((int) $company->id, (int) $v1['version_id']);
        $removedOnRestore = $restorePreview['plan']['nodes']['removed'] ?? [];
        self::assertCount(1, $removedOnRestore);
        self::assertSame('dept_fin', $removedOnRestore[0]['node_id']);
        self::assertContains('deactivate', $removedOnRestore[0]['available_actions']);

        try {
            $service->restoreVersion((int) $company->id, (int) $owner->id, (int) $v1['version_id']);
            self::fail('Snapshot restore must require an explicit decision for records absent from the restored graph.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            self::assertArrayHasKey('removal_decisions', $exception->errors());
        }

        $restored = $service->restoreVersion(
            (int) $company->id,
            (int) $owner->id,
            (int) $v1['version_id'],
            [['node_id' => 'dept_fin', 'action' => 'deactivate']]
        );
        self::assertGreaterThan((int) $v2['version_number'], (int) $restored['version_number']);
        $this->assertDatabaseHas('company_departments', [
            'company_id' => $company->id,
            'code' => 'FIN',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('company_departments', [
            'id' => DB::table('company_departments')->where('company_id', $company->id)->where('code', 'FIN')->value('id'),
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('company_org_architecture_versions', [
            'id' => $v1['version_id'],
            'version_number' => $v1['version_number'],
        ]);
        $this->assertDatabaseHas('audit_events', [
            'company_id' => $company->id,
            'event' => 'COMPANY ORGANIZATION ARCHITECTURE RESTORED',
            'auditable_id' => $restored['version_id'],
        ]);
    }
    private function withCompanyHeadquarters(array $graph, ?int $existingBranchId = null): array
    {
        $graph['nodes'] = $graph['nodes'] ?? [];
        $graph['edges'] = $graph['edges'] ?? [];
        $company = null;
        foreach ($graph['nodes'] as $node) {
            if (($node['type'] ?? '') === 'company') {
                $company = $node;
                break;
            }
        }
        if (!$company) {
            $company = ['id' => 'company-root', 'type' => 'company', 'label' => 'Test Company'];
            $graph['nodes'][] = $company;
        }

        $headquarters = null;
        foreach ($graph['nodes'] as &$node) {
            $code = strtoupper((string) ($node['data']['code'] ?? $node['code'] ?? ''));
            if (($node['type'] ?? '') === 'headquarters' || (($node['type'] ?? '') === 'branch' && $code === 'HQ')) {
                $node['type'] = 'headquarters';
                $headquarters = $node;
                break;
            }
        }
        unset($node);

        if (!$headquarters) {
            $headquarters = [
                'id' => 'headquarters-root',
                'type' => 'headquarters',
                'entity_id' => $existingBranchId,
                'label' => 'Headquarters',
                'data' => ['code' => $existingBranchId ? 'HQ' : 'HEADQUARTERS', 'name' => 'Headquarters'],
            ];
            $graph['nodes'][] = $headquarters;
        }

        $hasEdge = false;
        foreach ($graph['edges'] as $edge) {
            if (($edge['type'] ?? '') === 'CONTAINS'
                && ($edge['source'] ?? null) === $company['id']
                && ($edge['target'] ?? null) === $headquarters['id']) {
                $hasEdge = true;
                break;
            }
        }
        if (!$hasEdge) {
            $graph['edges'][] = [
                'source' => $company['id'],
                'target' => $headquarters['id'],
                'type' => 'CONTAINS',
            ];
        }

        return $graph;
    }

}
