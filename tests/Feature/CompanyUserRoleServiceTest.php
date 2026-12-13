<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\CompanyUserRoleService;
use App\Support\CompanyAuthorizer;
use App\Support\CompanyRoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class CompanyUserRoleServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_multiple_concurrent_roles_union_permissions_without_changing_legacy_primary_role(): void
    {
        $company = Company::create(['name' => 'Multi-role Company', 'is_active' => true]);
        $owner = User::create(['name' => 'Owner', 'email' => 'owner-' . uniqid() . '@example.test', 'password' => 'test-password']);
        $owner->companies()->attach($company->id, ['role_code' => 'owner', 'is_active' => true]);

        $employee = User::create(['name' => 'Employee', 'email' => 'employee-' . uniqid() . '@example.test', 'password' => 'test-password']);
        $employee->companies()->attach($company->id, ['role_code' => 'viewer', 'is_active' => true]);

        CompanyRoleService::ensureDefaults((int) $company->id);
        foreach ([
            'custom_finance_reader' => ['finance.view'],
            'custom_inventory_reader' => ['inventory.view'],
        ] as $code => $permissions) {
            DB::table('company_roles')->insert([
                'company_id' => $company->id,
                'role_code' => $code,
                'name' => $code,
                'permissions' => json_encode($permissions),
                'is_system' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $assignments = app(CompanyUserRoleService::class);
        $assignments->assign((int) $company->id, (int) $employee->id, 'custom_finance_reader', null, (int) $owner->id);
        $assignments->assign((int) $company->id, (int) $employee->id, 'custom_inventory_reader', null, (int) $owner->id);

        $membership = DB::table('company_user')->where('company_id', $company->id)->where('user_id', $employee->id)->first();
        self::assertSame('viewer', $membership->role_code, 'A secondary role must not overwrite the legacy primary fallback.');

        $codes = $assignments->roleCodes((int) $company->id, (int) $employee->id, (string) $membership->role_code);
        self::assertContains('viewer', $codes);
        self::assertContains('custom_finance_reader', $codes);
        self::assertContains('custom_inventory_reader', $codes);

        $request = Request::create('/');
        $request->setUserResolver(static fn () => $employee);
        $request->attributes->set('activeCompany', $company);

        self::assertTrue(CompanyAuthorizer::hasPermission($request, 'finance.view'));
        self::assertTrue(CompanyAuthorizer::hasPermission($request, 'inventory.view'));
        self::assertFalse(CompanyAuthorizer::hasPermission($request, 'inventory.transfer'));
    }

    public function test_first_graph_role_can_become_primary_and_updates_legacy_fallback(): void
    {
        $company = Company::create(['name' => 'Primary role Company', 'is_active' => true]);
        $owner = User::create(['name' => 'Owner', 'email' => 'owner-' . uniqid() . '@example.test', 'password' => 'test-password']);
        $owner->companies()->attach($company->id, ['role_code' => 'owner', 'is_active' => true]);
        $employee = User::create(['name' => 'Employee', 'email' => 'employee-' . uniqid() . '@example.test', 'password' => 'test-password']);
        $employee->companies()->attach($company->id, ['role_code' => 'viewer', 'is_active' => true]);

        CompanyRoleService::ensureDefaults((int) $company->id);
        DB::table('company_roles')->insert([
            'company_id' => $company->id,
            'role_code' => 'custom_primary_sales',
            'name' => 'Sales Primary',
            'permissions' => json_encode(['sales.view']),
            'is_system' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CompanyUserRoleService::class)->assign(
            (int) $company->id,
            (int) $employee->id,
            'custom_primary_sales',
            null,
            (int) $owner->id,
            true
        );

        self::assertSame('custom_primary_sales', DB::table('company_user')->where('company_id', $company->id)->where('user_id', $employee->id)->value('role_code'));
        self::assertDatabaseHas('company_user_roles', [
            'company_id' => $company->id,
            'user_id' => $employee->id,
            'role_code' => 'custom_primary_sales',
            'is_primary' => true,
            'is_active' => true,
        ]);
        self::assertDatabaseHas('company_user_roles', [
            'company_id' => $company->id,
            'user_id' => $employee->id,
            'role_code' => 'viewer',
            'is_primary' => false,
            'is_active' => true,
        ]);
    }

    public function test_secondary_role_permissions_are_limited_to_the_membership_branch_and_inactive_roles_stop_authorizing(): void
    {
        $company = Company::create(['name' => 'Branch Role Company', 'is_active' => true]);
        $branchOne = (int) DB::table('branches')->insertGetId([
            'company_id' => $company->id, 'code' => 'BR-1', 'name' => 'Branch One',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $branchTwo = (int) DB::table('branches')->insertGetId([
            'company_id' => $company->id, 'code' => 'BR-2', 'name' => 'Branch Two',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $owner = User::create(['name' => 'Owner', 'email' => 'owner-' . uniqid() . '@example.test', 'password' => 'test-password']);
        $owner->companies()->attach($company->id, ['role_code' => 'owner', 'is_active' => true]);

        $employee = User::create(['name' => 'Branch Employee', 'email' => 'branch-employee-' . uniqid() . '@example.test', 'password' => 'test-password']);
        $employee->companies()->attach($company->id, ['role_code' => 'viewer', 'branch_id' => $branchOne, 'is_active' => true]);
        CompanyRoleService::ensureDefaults((int) $company->id);

        foreach ([
            'custom_branch_one' => ['finance.view'],
            'custom_branch_two' => ['inventory.view'],
        ] as $code => $permissions) {
            DB::table('company_roles')->insert([
                'company_id' => $company->id,
                'role_code' => $code,
                'name' => $code,
                'permissions' => json_encode($permissions),
                'is_system' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $roles = app(CompanyUserRoleService::class);
        $roles->assign((int) $company->id, (int) $employee->id, 'custom_branch_one', $branchOne, (int) $owner->id);
        $roles->assign((int) $company->id, (int) $employee->id, 'custom_branch_two', $branchTwo, (int) $owner->id);

        $request = Request::create('/');
        $request->setUserResolver(static fn () => $employee);
        $request->attributes->set('activeCompany', $company);

        self::assertTrue(CompanyAuthorizer::hasPermission($request, 'finance.view'));
        self::assertFalse(CompanyAuthorizer::hasPermission($request, 'finance.post'));

        DB::table('company_roles')->where('company_id', $company->id)->where('role_code', 'custom_branch_one')
            ->update(['is_active' => false, 'updated_at' => now()]);

        self::assertFalse(CompanyAuthorizer::hasPermission($request, 'finance.view'));
        self::assertSame('viewer', DB::table('company_user')->where('company_id', $company->id)->where('user_id', $employee->id)->value('role_code'));
    }

    public function test_owner_and_admin_cannot_be_assigned_as_secondary_roles(): void
    {
        $company = Company::create(['name' => 'Protected roles Company', 'is_active' => true]);
        $owner = User::create(['name' => 'Owner', 'email' => 'owner-' . uniqid() . '@example.test', 'password' => 'test-password']);
        $owner->companies()->attach($company->id, ['role_code' => 'owner', 'is_active' => true]);
        $employee = User::create(['name' => 'Employee', 'email' => 'employee-' . uniqid() . '@example.test', 'password' => 'test-password']);
        $employee->companies()->attach($company->id, ['role_code' => 'viewer', 'is_active' => true]);
        CompanyRoleService::ensureDefaults((int) $company->id);

        try {
            app(CompanyUserRoleService::class)->assign(
                (int) $company->id,
                (int) $employee->id,
                'admin',
                null,
                (int) $owner->id
            );
            self::fail('Expected protected administrator-role assignment to be rejected.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('graph', $exception->errors());
        }

        self::assertSame('viewer', DB::table('company_user')->where('company_id', $company->id)->where('user_id', $employee->id)->value('role_code'));
    }
}
