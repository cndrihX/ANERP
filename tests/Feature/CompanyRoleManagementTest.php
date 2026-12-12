<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Support\CompanyPermissionMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CompanyRoleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_owner_can_create_a_custom_role_with_module_permissions(): void
    {
        [$owner, $company] = $this->workspace();

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->post(route('company.roles.store'), [
                'name' => 'Branch IT Manager',
                'description' => 'Branch-level IT and reporting access.',
                'permissions' => ['inventory.view', 'reports.view', 'company.settings.manage'],
            ])
            ->assertRedirect(route('company.roles.index'));

        $this->assertDatabaseHas('company_roles', [
            'company_id' => $company->id,
            'role_code' => 'custom_branch_it_manager',
            'name' => 'Branch IT Manager',
            'is_system' => false,
        ]);

        self::assertTrue(CompanyPermissionMap::allows('custom_branch_it_manager', 'inventory.view', (int) $company->id));
        self::assertTrue(CompanyPermissionMap::allows('custom_branch_it_manager', 'reports.view', (int) $company->id));
        self::assertFalse(CompanyPermissionMap::allows('custom_branch_it_manager', 'payroll.approve', (int) $company->id));
    }

    public function test_custom_role_can_be_assigned_and_cannot_be_deleted_while_in_use(): void
    {
        [$owner, $company, $branch] = $this->workspace();
        DB::table('company_roles')->insert([
            'company_id' => $company->id,
            'role_code' => 'custom_payroll_observer',
            'name' => 'Payroll Observer',
            'description' => 'Read-only payroll visibility.',
            'permissions' => json_encode(['payroll.view']),
            'is_system' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $member = User::create([
            'name' => 'Payroll Observer',
            'email' => 'payroll-observer-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $member->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'test-encrypted-secret'])->save();
        $member->companies()->attach($company->id, [
            'role_code' => 'viewer',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->patch(route('company.users.update', $member->id), [
                'role_code' => 'custom_payroll_observer',
                'branch_id' => $branch->id,
                'is_active' => 1,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $member->id,
            'role_code' => 'custom_payroll_observer',
        ]);

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->delete(route('company.roles.destroy', 'custom_payroll_observer'))
            ->assertStatus(409);

        $this->assertDatabaseHas('company_roles', [
            'company_id' => $company->id,
            'role_code' => 'custom_payroll_observer',
        ]);
    }


    public function test_linking_an_employee_record_keeps_the_company_membership_role_as_the_source_of_module_access(): void
    {
        [$owner, $company, $branch] = $this->workspace();
        $staff = User::create([
            'name' => 'HR Staff',
            'email' => 'hr-staff-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $staff->companies()->attach($company->id, [
            'role_code' => 'hr_staff',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $hrManager = User::create([
            'name' => 'HR Manager',
            'email' => 'hr-manager-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $hrManager->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'test-encrypted-secret'])->save();
        $hrManager->companies()->attach($company->id, [
            'role_code' => 'hr_manager',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $this->actingAs($hrManager)
            ->withSession($this->companySession($hrManager, $company))
            ->post(route('hr.employees.store'), [
                'employee_number' => 'HR-' . uniqid(),
                'first_name' => 'Test',
                'last_name' => 'HR Staff',
                'department' => 'Human Resources',
                'job_title' => 'HR Officer',
                'user_id' => $staff->id,
                'branch_id' => $branch->id,
                'base_salary' => '500.00',
                'pay_frequency' => 'monthly',
                'tax_residency' => 'resident',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('employees', [
            'company_id' => $company->id,
            'user_id' => $staff->id,
            'first_name' => 'Test',
            'last_name' => 'HR Staff',
        ]);
        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $staff->id,
            'role_code' => 'hr_staff',
            'is_active' => true,
        ]);

        self::assertTrue(CompanyPermissionMap::allows('hr_staff', 'hr.people.view', (int) $company->id));
        self::assertFalse(CompanyPermissionMap::allows('hr_staff', 'payroll.view', (int) $company->id));
    }

    public function test_it_manager_cannot_delegate_finance_or_payroll_approval_they_do_not_have(): void
    {
        [$owner, $company] = $this->workspace();
        $itManager = User::create([
            'name' => 'IT Manager',
            'email' => 'it-manager-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $itManager->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'test-encrypted-secret'])->save();
        $itManager->companies()->attach($company->id, [
            'role_code' => 'it_manager',
            'is_active' => true,
        ]);

        $this->actingAs($itManager)
            ->withSession($this->companySession($itManager, $company))
            ->post(route('company.roles.store'), [
                'name' => 'Delegated Payroll Approver',
                'description' => 'This must be rejected as an elevation attempt.',
                'permissions' => ['payroll.view', 'payroll.approve', 'finance.post'],
            ])
            ->assertForbidden();

        $this->actingAs($itManager)
            ->withSession($this->companySession($itManager, $company))
            ->post(route('company.users.create'), [
                'name' => 'Finance HOD',
                'email' => 'finance-hod-' . uniqid() . '@example.test',
                'role_code' => 'finance_hod',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('company_roles', [
            'company_id' => $company->id,
            'role_code' => 'custom_delegated_payroll_approver',
        ]);
    }

    public function test_create_read_update_and_delete_are_independent_role_permissions(): void
    {
        [$owner, $company] = $this->workspace();

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->post(route('company.roles.store'), [
                'name' => 'HR Employee Data Clerk',
                'description' => 'Can create and read employee records but cannot edit or delete.',
                'permissions' => [
                    'crud.hr.people.read',
                    'crud.hr.people.create',
                ],
            ])
            ->assertRedirect(route('company.roles.index'));

        $roleCode = 'custom_hr_employee_data_clerk';
        self::assertTrue(CompanyPermissionMap::allows($roleCode, 'crud.hr.people.read', (int) $company->id));
        self::assertTrue(CompanyPermissionMap::allows($roleCode, 'crud.hr.people.create', (int) $company->id));
        self::assertFalse(CompanyPermissionMap::allows($roleCode, 'crud.hr.people.update', (int) $company->id));
        self::assertFalse(CompanyPermissionMap::allows($roleCode, 'crud.hr.people.delete', (int) $company->id));
        self::assertFalse(CompanyPermissionMap::allows($roleCode, 'crud.hr.leave.read', (int) $company->id));
    }

    public function test_hr_staff_with_only_employee_read_cannot_open_leave_or_attendance(): void
    {
        [$owner, $company, $branch] = $this->workspace();
        $staff = User::create([
            'name' => 'HR Staff Read Only',
            'email' => 'hr-read-only-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $staff->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'test-encrypted-secret'])->save();
        $staff->companies()->attach($company->id, [
            'role_code' => 'hr_staff',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $session = $this->companySession($staff, $company);
        $this->actingAs($staff)->withSession($session)
            ->get(route('hr.index'))
            ->assertOk();
        $this->get(route('hr.leave.index'))->assertForbidden();
        $this->get(route('hr.attendance.index'))->assertForbidden();

        self::assertTrue(CompanyPermissionMap::allows('hr_staff', 'crud.hr.people.read', (int) $company->id));
        self::assertFalse(CompanyPermissionMap::allows('hr_staff', 'crud.hr.people.update', (int) $company->id));
        self::assertFalse(CompanyPermissionMap::allows('hr_staff', 'crud.hr.leave.read', (int) $company->id));
    }

    public function test_manager_write_is_queued_for_department_hod_while_hod_can_act_directly(): void
    {
        [$owner, $company] = $this->workspace();
        $policies = app(\App\Services\CompanyApprovalPolicyService::class);

        self::assertTrue($policies->shouldQueue((int) $company->id, 'hr_manager', 'hr', 'people', 'update'));
        self::assertFalse($policies->shouldQueue((int) $company->id, 'hr_hod', 'hr', 'people', 'update'));
        self::assertSame(['hr_hod'], $policies->approverRoles((int) $company->id, 'hr', 'people', 'update'));
    }

    public function test_builtin_owner_and_admin_security_profiles_cannot_be_edited(): void
    {
        [$owner, $company] = $this->workspace();

        $response = $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->patch(route('company.roles.update', 'admin'), [
                'name' => 'Reduced Administrator',
                'description' => 'Must not replace the protected security profile.',
                'permissions' => ['inventory.view'],
            ]);

        $response->assertForbidden();
    }

    private function workspace(): array
    {
        $owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $owner->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'test-encrypted-secret'])->save();
        $company = Company::create(['name' => 'Role test company', 'is_active' => true]);
        $branch = Branch::create([
            'company_id' => $company->id,
            'code' => 'HQ',
            'name' => 'Head Office',
            'is_active' => true,
        ]);
        $owner->companies()->attach($company->id, ['role_code' => 'owner', 'is_active' => true]);

        return [$owner, $company, $branch];
    }

    private function companySession(User $user, Company $company): array
    {
        return ['active_company_id' => $company->id, 'mfa_verified_user_id' => $user->id];
    }
}
