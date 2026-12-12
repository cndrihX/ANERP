<?php

namespace Tests\Unit;

use App\Support\CompanyModuleCatalog;
use App\Support\CompanyPermissionMap;
use Illuminate\Http\Request;
use Tests\TestCase;

final class CompanyCrudPermissionTest extends TestCase
{
    public function test_every_catalogued_submodule_has_a_read_permission_code(): void
    {
        foreach (CompanyModuleCatalog::all() as $module) {
            foreach ($module['submodules'] as $submodule) {
                $code = 'crud.' . $module['key'] . '.' . $submodule['key'] . '.read';
                $this->assertContains($code, CompanyPermissionMap::permissionCodes());
            }
        }
    }

    public function test_audit_roles_are_separately_scoped_and_read_only(): void
    {
        $matrix = CompanyPermissionMap::matrix();
        $this->assertContains('audit.view.finance', $matrix['audit_hod']);
        $this->assertContains('audit.view.hr', $matrix['audit_hod']);
        $this->assertContains('audit.view.inventory', $matrix['audit_staff']);
        $this->assertNotContains('audit.view.finance', $matrix['audit_staff']);

        $codes = CompanyModuleCatalog::crudPermissionCodes();
        $this->assertContains('crud.audit.finance.read', $codes);
        $this->assertNotContains('crud.audit.finance.create', $codes);
        $this->assertNotContains('crud.audit.finance.update', $codes);
        $this->assertNotContains('crud.audit.finance.delete', $codes);
    }

    public function test_audit_and_approval_page_reads_are_attributed_to_system_audit(): void
    {
        self::assertSame(
            ['module' => 'system', 'submodule' => 'audit-access'],
            CompanyModuleCatalog::auditModuleForPath('/audit/hr')
        );
        self::assertSame(
            ['module' => 'system', 'submodule' => 'approvals'],
            CompanyModuleCatalog::auditModuleForPath('/approvals/42/attachments/abc.enc')
        );
        self::assertSame(
            ['module' => 'system', 'submodule' => 'security'],
            CompanyModuleCatalog::auditModuleForPath('/security/mfa')
        );
    }

    public function test_audit_scope_permissions_are_not_user_override_grantable(): void
    {
        self::assertFalse(CompanyPermissionMap::isUserGrantable('audit.view.finance'));
        self::assertFalse(CompanyPermissionMap::isUserGrantable('audit.view.hr'));
        self::assertFalse(CompanyPermissionMap::isUserGrantable('crud.audit.hr.read'));
        self::assertFalse(CompanyPermissionMap::isUserGrantable('system.network.configure'));
        self::assertFalse(CompanyPermissionMap::isUserGrantable('system.license.revalidate'));
    }

    public function test_crud_operation_is_derived_from_method_and_route_action(): void
    {
        $this->assertSame(
            'crud.finance.payments.create',
            CompanyModuleCatalog::crudPermissionForRequest(Request::create('/finance/payments', 'POST'))
        );
        $this->assertSame(
            'crud.finance.payments.update',
            CompanyModuleCatalog::crudPermissionForRequest(Request::create('/finance/payments/42/post', 'POST'))
        );
        $this->assertSame(
            'crud.hr.attendance.create',
            CompanyModuleCatalog::crudPermissionForRequest(Request::create('/hr/attendance', 'POST'))
        );
        $this->assertSame(
            'crud.hr.leave.create',
            CompanyModuleCatalog::crudPermissionForRequest(Request::create('/hr/leave-types', 'POST'))
        );
        $this->assertSame(
            'crud.inventory.products.delete',
            CompanyModuleCatalog::crudPermissionForRequest(Request::create('/inventory/products/42', 'DELETE'))
        );
        $this->assertSame(
            'crud.audit.hr.read',
            CompanyModuleCatalog::crudPermissionForRequest(Request::create('/audit/hr', 'GET'))
        );
    }

    public function test_any_legacy_warehouse_read_alias_seeds_the_warehouse_crud_read_grant(): void
    {
        $permissions = CompanyPermissionMap::matrix()['procurement_manager'];
        $grants = CompanyModuleCatalog::defaultCrudPermissions($permissions);

        self::assertContains('crud.inventory.warehouses.read', $grants);
        self::assertContains('crud.inventory.movements.read', $grants);
    }

    public function test_existing_grants_never_implicitly_receive_delete(): void
    {
        $permissions = CompanyModuleCatalog::defaultCrudPermissions(['hr.view', 'hr.manage', 'hr.leave.submit']);
        $this->assertContains('crud.hr.people.read', $permissions);
        $this->assertContains('crud.hr.people.update', $permissions);
        $this->assertContains('crud.hr.leave.create', $permissions);
        $this->assertNotContains('crud.hr.people.delete', $permissions);
        $this->assertNotContains('crud.hr.leave.delete', $permissions);
    }

    public function test_inventory_valuation_policy_update_uses_update_crud_permission(): void
    {
        $request = Request::create('/inventory/costing', 'POST');

        self::assertSame(
            ['module' => 'inventory', 'submodule' => 'movements'],
            CompanyModuleCatalog::moduleScopeForPath('/inventory/costing')
        );
        self::assertSame(
            'crud.inventory.movements.update',
            CompanyModuleCatalog::crudPermissionForRequest($request)
        );
    }

    public function test_system_settings_are_update_operations_and_audit_is_read_only(): void
    {
        $this->assertSame(
            'crud.company.system-settings.update',
            CompanyModuleCatalog::crudPermissionForRequest(Request::create('/company/system-settings', 'POST'))
        );
        $this->assertSame(
            'crud.company.system-settings.update',
            CompanyModuleCatalog::crudPermissionForRequest(Request::create('/company/system-settings/test-smtp', 'POST'))
        );
    }
}
