<?php

namespace Tests\\Feature;

use App\\Models\\Company;
use App\\Models\\User;
use App\\Services\\OrganizationArchitectureService;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Tests\\TestCase;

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
        $this->expectException(\\Illuminate\\Validation\\ValidationException::class);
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
            $service->publish((int)$company->id,(int)$owner->id,(int)$state['revision'],$graph);
            self::fail('Expected a role delegation rejection.');
        } catch (\\Illuminate\\Validation\\ValidationException) {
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
        $this->expectException(\\Illuminate\\Validation\\ValidationException::class);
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
            $service->publish((int)$company->id,(int)$owner->id,(int)$state['revision'],$graph);
            self::fail('Expected protected permission override to be rejected.');
        } catch (\\Illuminate\\Validation\\ValidationException) {
            $this->assertDatabaseMissing('company_user_permissions',[
                'company_id'=>$company->id,'user_id'=>$member->id,'permission_code'=>'payroll.approve',
            ]);
        }
    }
}
