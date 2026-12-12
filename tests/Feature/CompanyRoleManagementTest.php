<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Support\CompanyPermissionMap;
use Illuminate\Support\Facades\Crypt;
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
        $hrHod = User::create([
            'name' => 'HR HOD',
            'email' => 'hr-hod-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $hrHod->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'test-encrypted-secret'])->save();
        $hrHod->companies()->attach($company->id, [
            'role_code' => 'hr_hod',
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
            ->assertRedirect(route('approvals.index'))
            ->assertSessionHasNoErrors();

        $approval = DB::table('approval_requests')
            ->where('company_id', $company->id)
            ->where('initiator_user_id', $hrManager->id)
            ->where('module_key', 'hr')
            ->where('submodule_key', 'people')
            ->where('action_key', 'create')
            ->firstOrFail();

        $this->actingAs($hrHod)
            ->withSession($this->companySession($hrHod, $company))
            ->post(route('approvals.approve', $approval->id))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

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

    public function test_custom_employee_creator_can_create_without_hr_manage_or_a_fixed_hr_role(): void
    {
        [$owner, $company, $branch] = $this->workspace();
        DB::table('company_roles')->insert([
            'company_id' => $company->id,
            'role_code' => 'custom_hr_creator',
            'name' => 'HR Employee Creator',
            'description' => 'Independent employee create permission.',
            'permissions' => json_encode(['crud.hr.people.read', 'crud.hr.people.create'], JSON_THROW_ON_ERROR),
            'is_system' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $creator = User::create([
            'name' => 'HR Data Creator',
            'email' => 'hr-data-creator-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $creator->companies()->attach($company->id, [
            'role_code' => 'custom_hr_creator',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $hod = User::create([
            'name' => 'HR Approver',
            'email' => 'hr-approver-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $hod->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'test-encrypted-secret'])->save();
        $hod->companies()->attach($company->id, [
            'role_code' => 'hr_hod',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $employeeNumber = 'CUSTOM-HR-' . uniqid();
        $this->actingAs($creator)
            ->withSession($this->companySession($creator, $company))
            ->get(route('hr.index'))
            ->assertOk()
            ->assertSee('Submit employee creation');

        $this->post(route('hr.employees.store'), [
            'employee_number' => $employeeNumber,
            'first_name' => 'Granular',
            'last_name' => 'Creator',
            'department' => 'Human Resources',
            'base_salary' => 900,
            'pay_frequency' => 'monthly',
            'tax_residency' => 'resident',
        ])->assertRedirect(route('approvals.index'));

        $approval = DB::table('approval_requests')->where('company_id', $company->id)
            ->where('initiator_user_id', $creator->id)->where('module_key', 'hr')
            ->where('submodule_key', 'people')->where('action_key', 'create')->firstOrFail();
        self::assertSame('pending', $approval->status);

        $this->actingAs($hod)
            ->withSession($this->companySession($hod, $company))
            ->post(route('approvals.approve', $approval->id))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'company_id' => $company->id,
            'employee_number' => $employeeNumber,
            'first_name' => 'Granular',
            'last_name' => 'Creator',
            'user_id' => null,
        ]);
    }

    public function test_employee_update_can_link_an_optional_company_login_account(): void
    {
        [$owner, $company, $branch] = $this->workspace();
        $employeeNumber = 'HR-LINK-' . uniqid();

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->post(route('hr.employees.store'), [
                'employee_number' => $employeeNumber,
                'first_name' => 'Unlinked',
                'last_name' => 'Employee',
                'department' => 'Operations',
                'branch_id' => $branch->id,
                'base_salary' => 800,
                'pay_frequency' => 'monthly',
                'tax_residency' => 'resident',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $employeeId = (int) DB::table('employees')->where('company_id', $company->id)
            ->where('employee_number', $employeeNumber)->value('id');
        self::assertGreaterThan(0, $employeeId);

        DB::table('company_roles')->insert([
            'company_id' => $company->id,
            'role_code' => 'custom_hr_editor',
            'name' => 'HR Employee Editor',
            'description' => 'Independent employee update permission.',
            'permissions' => json_encode(['crud.hr.people.read', 'crud.hr.people.update'], JSON_THROW_ON_ERROR),
            'is_system' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $editor = User::create([
            'name' => 'HR Editor',
            'email' => 'hr-editor-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $editor->companies()->attach($company->id, [
            'role_code' => 'custom_hr_editor',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $account = User::create([
            'name' => 'Linked Staff Login',
            'email' => 'linked-staff-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $account->companies()->attach($company->id, [
            'role_code' => 'hr_staff',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $hod = User::create([
            'name' => 'HR HOD Link Approver',
            'email' => 'hr-hod-link-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $hod->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'test-encrypted-secret'])->save();
        $hod->companies()->attach($company->id, [
            'role_code' => 'hr_hod',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $this->actingAs($editor)
            ->withSession($this->companySession($editor, $company))
            ->patch(route('hr.employees.update', $employeeId), [
                'first_name' => 'Linked',
                'user_id' => $account->id,
            ])
            ->assertRedirect(route('approvals.index'));

        $approval = DB::table('approval_requests')->where('company_id', $company->id)
            ->where('initiator_user_id', $editor->id)->where('module_key', 'hr')
            ->where('submodule_key', 'people')->where('action_key', 'update')->firstOrFail();
        $this->actingAs($hod)
            ->withSession($this->companySession($hod, $company))
            ->post(route('approvals.approve', $approval->id))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'id' => $employeeId,
            'user_id' => $account->id,
            'first_name' => 'Linked',
        ]);
        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $account->id,
            'role_code' => 'hr_staff',
            'is_active' => true,
        ]);
    }

    public function test_hr_hod_deletion_request_requires_explicit_delete_permission_and_respects_branch(): void
    {
        [$owner, $company, $branch] = $this->workspace();
        $hod = User::create([
            'name' => 'HR HOD Offboarding',
            'email' => 'hr-hod-offboard-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $hod->companies()->attach($company->id, [
            'role_code' => 'hr_hod',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        DB::table('company_user_permissions')->insert([
            'company_id' => $company->id,
            'user_id' => $hod->id,
            'permission_code' => 'crud.hr.people.delete',
            'effect' => 'allow',
            'granted_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $employeeId = DB::table('employees')->insertGetId([
            'company_id' => $company->id,
            'employee_number' => 'OFFBOARD-' . uniqid(),
            'first_name' => 'Branch',
            'last_name' => 'Employee',
            'department' => 'Operations',
            'branch_id' => $branch->id,
            'base_salary' => 700,
            'pay_frequency' => 'monthly',
            'tax_residency' => 'resident',
            'status' => 'active',
            'currency' => 'PGK',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($hod)
            ->withSession($this->companySession($hod, $company))
            ->post(route('company.governance.employees.deletion.request', $employeeId))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('company_employee_deletion_requests', [
            'company_id' => $company->id,
            'employee_id' => $employeeId,
            'requested_by' => $hod->id,
            'status' => 'pending_admin',
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $employeeId,
            'status' => 'active',
        ]);
    }


    public function test_company_admin_offboarding_reassigns_pending_approval_and_unlinks_employee_login(): void
    {
        [$owner, $company, $branch] = $this->workspace();
        $target = User::create([
            'name' => 'Departing HR HOD',
            'email' => 'departing-hod-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $target->companies()->attach($company->id, [
            'role_code' => 'hr_hod', 'branch_id' => $branch->id, 'is_active' => true,
        ]);
        $replacement = User::create([
            'name' => 'Replacement HR HOD',
            'email' => 'replacement-hod-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $replacement->companies()->attach($company->id, [
            'role_code' => 'hr_hod', 'branch_id' => $branch->id, 'is_active' => true,
        ]);
        $initiator = User::create([
            'name' => 'HR Manager Requester',
            'email' => 'hr-manager-requester-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $initiator->companies()->attach($company->id, [
            'role_code' => 'hr_manager', 'branch_id' => $branch->id, 'is_active' => true,
        ]);

        $employeeId = DB::table('employees')->insertGetId([
            'company_id' => $company->id,
            'user_id' => $target->id,
            'employee_number' => 'OFFBOARD-LINK-' . uniqid(),
            'first_name' => 'Departing',
            'last_name' => 'HOD',
            'department' => 'Human Resources',
            'branch_id' => $branch->id,
            'base_salary' => 1200,
            'pay_frequency' => 'monthly',
            'tax_residency' => 'resident',
            'status' => 'active',
            'currency' => 'PGK',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $deletionId = DB::table('company_employee_deletion_requests')->insertGetId([
            'company_id' => $company->id,
            'employee_id' => $employeeId,
            'target_user_id' => $target->id,
            'requested_by' => $initiator->id,
            'status' => 'pending_admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $approvalId = DB::table('approval_requests')->insertGetId([
            'company_id' => $company->id,
            'initiator_user_id' => $initiator->id,
            'initiator_name' => $initiator->name,
            'initiator_email' => $initiator->email,
            'initiator_role_code' => 'hr_manager',
            'module_key' => 'hr',
            'submodule_key' => 'people',
            'action_key' => 'create',
            'route_name' => 'hr.employees.store',
            'request_method' => 'POST',
            'request_uri' => '/hr/employees',
            'payload_encrypted' => Crypt::encryptString('{}'),
            'approver_role_codes' => json_encode(['hr_hod'], JSON_THROW_ON_ERROR),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $backupPath = tempnam(sys_get_temp_dir(), 'anerp-test-backup-');
        file_put_contents($backupPath, 'verified database backup test fixture');
        $backupService = \Mockery::mock(\App\Services\DatabaseBackupService::class);
        $backupService->shouldReceive('backup')->once()->andReturn([
            'filename' => 'anerp-test-backup.dump',
            'path' => $backupPath,
        ]);
        $this->instance(\App\Services\DatabaseBackupService::class, $backupService);

        $notifications = \Mockery::mock(\App\Services\CompanyNotificationService::class);
        $notifications->shouldReceive('notifyUser')->once();
        $notifications->shouldReceive('notifyRole')->once();
        $this->instance(\App\Services\CompanyNotificationService::class, $notifications);

        try {
            $this->actingAs($owner)
                ->withSession($this->companySession($owner, $company))
                ->post(route('company.governance.employees.deletion.decide', $deletionId), [
                    'decision' => 'approve',
                    'reassigned_to' => $replacement->id,
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        } finally {
            @unlink($backupPath);
        }

        $this->assertDatabaseHas('employees', [
            'id' => $employeeId,
            'user_id' => null,
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $target->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('approval_requests', [
            'id' => $approvalId,
            'status' => 'pending',
            'assigned_reviewer_user_id' => $replacement->id,
        ]);
        $this->assertDatabaseHas('company_employee_deletion_requests', [
            'id' => $deletionId,
            'status' => 'executed',
            'reassigned_to' => $replacement->id,
        ]);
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

    public function test_explicit_multi_stage_policy_cannot_be_bypassed_by_a_direct_hr_hod_role(): void
    {
        [$owner, $company] = $this->workspace();
        $policies = app(\App\Services\CompanyApprovalPolicyService::class);
        $policies->policyFor((int) $company->id, 'hr', 'people', 'create');
        DB::table('company_approval_policies')->where('company_id', $company->id)
            ->where('module_key', 'hr')->where('submodule_key', 'people')->where('action_key', 'create')
            ->update([
                'approval_required' => false,
                'approval_stage_role_codes' => json_encode(['hr_hod', 'hr_payroll_hod'], JSON_THROW_ON_ERROR),
            ]);

        self::assertTrue($policies->shouldQueue((int) $company->id, 'hr_hod', 'hr', 'people', 'create'));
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
