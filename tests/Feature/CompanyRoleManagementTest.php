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
            ->assertSessionHasErrors('permissions');

        $this->actingAs($itManager)
            ->withSession($this->companySession($itManager, $company))
            ->post(route('company.users.invite'), [
                'email' => 'finance-hod-' . uniqid() . '@example.test',
                'role_code' => 'finance_hod',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('company_roles', [
            'company_id' => $company->id,
            'role_code' => 'custom_delegated_payroll_approver',
        ]);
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
