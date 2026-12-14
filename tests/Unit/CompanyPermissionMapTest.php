<?php

namespace Tests\Unit;

use App\Support\CompanyPermissionMap;
use PHPUnit\Framework\TestCase;

final class CompanyPermissionMapTest extends TestCase
{
    public function test_owner_and_admin_have_tenant_permissions(): void
    {
        foreach (['owner', 'admin'] as $role) {
            self::assertTrue(CompanyPermissionMap::allows($role, 'finance.post'));
            self::assertTrue(CompanyPermissionMap::allows($role, 'payroll.approve'));
            self::assertTrue(CompanyPermissionMap::allows($role, 'roles.manage'));
        }
    }

    public function test_inventory_manager_cannot_post_finance_or_approve_procurement(): void
    {
        self::assertTrue(CompanyPermissionMap::allows('inventory_manager', 'inventory.manage'));
        self::assertFalse(CompanyPermissionMap::allows('inventory_manager', 'finance.post'));
        self::assertFalse(CompanyPermissionMap::allows('inventory_manager', 'procurement.approve'));
    }

    public function test_procurement_approver_is_separate_from_creator_permissions(): void
    {
        self::assertTrue(CompanyPermissionMap::allows('procurement_approver', 'procurement.approve'));
        self::assertFalse(CompanyPermissionMap::allows('procurement_approver', 'procurement.create'));
        self::assertFalse(CompanyPermissionMap::allows('procurement_manager', 'procurement.approve'));
    }

    public function test_supplier_invoice_match_and_approval_permissions_are_separated_by_role(): void
    {
        self::assertTrue(CompanyPermissionMap::allows('procurement_manager', 'procurement.invoice.match'));
        self::assertFalse(CompanyPermissionMap::allows('procurement_manager', 'procurement.invoice.approve'));
        self::assertTrue(CompanyPermissionMap::allows('procurement_approver', 'procurement.invoice.approve'));
        self::assertFalse(CompanyPermissionMap::allows('procurement_approver', 'procurement.invoice.match'));
        self::assertTrue(CompanyPermissionMap::allows('finance_manager', 'procurement.view'));
        self::assertTrue(CompanyPermissionMap::allows('finance_manager', 'procurement.invoice.match'));
        self::assertFalse(CompanyPermissionMap::allows('finance_manager', 'procurement.invoice.approve'));
        self::assertTrue(CompanyPermissionMap::allows('finance_hod', 'procurement.invoice.approve'));
        self::assertTrue(CompanyPermissionMap::allows('accountant', 'procurement.invoice.match'));
        self::assertFalse(CompanyPermissionMap::allows('accountant', 'procurement.invoice.approve'));
    }

    public function test_sales_manager_and_approver_permissions_are_separated(): void
    {
        self::assertTrue(CompanyPermissionMap::allows('sales_manager', 'sales.create'));
        self::assertTrue(CompanyPermissionMap::allows('sales_manager', 'sales.fulfill'));
        self::assertTrue(CompanyPermissionMap::allows('sales_cashier', 'sales.create'));
        self::assertTrue(CompanyPermissionMap::allows('sales_cashier', 'sales.fulfill'));
        self::assertFalse(CompanyPermissionMap::allows('sales_cashier', 'sales.approve'));
        self::assertFalse(CompanyPermissionMap::allows('sales_manager', 'sales.approve'));
        self::assertTrue(CompanyPermissionMap::allows('sales_approver', 'sales.approve'));
        self::assertFalse(CompanyPermissionMap::allows('sales_approver', 'sales.create'));
    }


    public function test_hr_payroll_and_it_hod_profiles_keep_approval_boundaries_separate(): void
    {
        self::assertTrue(CompanyPermissionMap::allows('hr_hod', 'hr.manage'));
        self::assertTrue(CompanyPermissionMap::allows('hr_hod', 'hr.leave.approve'));
        self::assertFalse(CompanyPermissionMap::allows('hr_hod', 'payroll.approve'));

        self::assertTrue(CompanyPermissionMap::allows('payroll_hod', 'payroll.approve'));
        self::assertFalse(CompanyPermissionMap::allows('payroll_hod', 'hr.manage'));
        self::assertTrue(CompanyPermissionMap::allows('payroll_manager', 'payroll.create'));
        self::assertFalse(CompanyPermissionMap::allows('payroll_manager', 'payroll.approve'));

        self::assertFalse(CompanyPermissionMap::allows('it_manager', 'roles.manage'));
        self::assertTrue(CompanyPermissionMap::allows('it_manager', 'company.settings.manage'));
        self::assertFalse(CompanyPermissionMap::allows('it_manager', 'finance.post'));
        self::assertFalse(CompanyPermissionMap::allows('it_manager', 'payroll.approve'));
    }

    public function test_viewer_is_read_only_and_unknown_roles_deny_by_default(): void
    {
        self::assertTrue(CompanyPermissionMap::allows('viewer', 'inventory.view'));
        self::assertFalse(CompanyPermissionMap::allows('viewer', 'inventory.manage'));
        self::assertFalse(CompanyPermissionMap::allows('viewer', 'payroll.view'));
        self::assertFalse(CompanyPermissionMap::allows('unrecognized_role', 'inventory.view'));
        self::assertFalse(CompanyPermissionMap::allows('owner', ''));
        self::assertFalse(CompanyPermissionMap::allows('owner', 'not.registered'));
    }

    public function test_retail_and_pos_profiles_keep_store_and_cashier_approval_boundaries(): void
    {
        self::assertTrue(CompanyPermissionMap::allows('retail_hod', 'sales.approve'));
        self::assertTrue(CompanyPermissionMap::allows('retail_hod', 'inventory.barcode.manage'));
        self::assertTrue(CompanyPermissionMap::allows('retail_manager', 'merchandising.manage'));
        self::assertTrue(CompanyPermissionMap::allows('retail_stock_controller', 'inventory.barcode.manage'));
        self::assertTrue(CompanyPermissionMap::allows('retail_stock_controller', 'inventory.transfer'));
        self::assertFalse(CompanyPermissionMap::allows('retail_staff', 'inventory.manage'));
        self::assertFalse(CompanyPermissionMap::allows('retail_staff', 'sales.approve'));
        self::assertFalse(CompanyPermissionMap::allows('retail_returns_officer', 'sales.approve'));

        self::assertTrue(CompanyPermissionMap::allows('pos_manager', 'sales.approve'));
        self::assertTrue(CompanyPermissionMap::allows('pos_cashier', 'sales.pos.view'));
        self::assertTrue(CompanyPermissionMap::allows('pos_cashier', 'sales.create'));
        self::assertFalse(CompanyPermissionMap::allows('pos_cashier', 'sales.approve'));
        self::assertFalse(CompanyPermissionMap::allows('pos_cashier', 'sales.pricing.manage'));
        self::assertTrue(CompanyPermissionMap::allows('pos_auditor', 'audit.view.sales'));
        self::assertFalse(CompanyPermissionMap::allows('pos_auditor', 'sales.create'));
    }


    public function test_company_module_catalogue_has_unique_module_and_submodule_keys(): void
    {
        $modules = CompanyPermissionMap::moduleCatalog();
        $moduleKeys = array_column($modules, 'key');

        self::assertCount(11, $moduleKeys, 'The OVA module catalogue must match the eleven canonical WEB business modules.');
        self::assertCount(count($moduleKeys), array_unique($moduleKeys), 'Top-level module keys must be unique.');

        foreach ($modules as $module) {
            $submoduleKeys = array_column($module['submodules'] ?? [], 'key');
            self::assertCount(
                count($submoduleKeys),
                array_unique($submoduleKeys),
                'Submodule keys must be unique within module ' . ($module['key'] ?? 'unknown') . '.',
            );
        }
    }

}
