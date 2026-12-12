<?php

namespace Tests\Unit;

use App\Support\CompanyPermissionMap;
use PHPUnit\Framework\TestCase;

final class CompanyGovernancePermissionTest extends TestCase
{
    public function test_only_company_system_administrator_profiles_can_manage_company_roles(): void
    {
        self::assertTrue(CompanyPermissionMap::allows('owner', 'roles.manage'));
        self::assertTrue(CompanyPermissionMap::allows('admin', 'roles.manage'));
        self::assertTrue(CompanyPermissionMap::allows('company_admin', 'roles.manage'));
        self::assertFalse(CompanyPermissionMap::allows('it_manager', 'roles.manage'));
        self::assertFalse(CompanyPermissionMap::allows('hr_hod', 'roles.manage'));
    }

    public function test_employee_creation_and_customisation_are_hr_scoped(): void
    {
        self::assertTrue(CompanyPermissionMap::allows('hr_hod', 'hr.manage'));
        self::assertTrue(CompanyPermissionMap::allows('hr_manager', 'hr.manage'));
        self::assertFalse(CompanyPermissionMap::allows('hr_staff', 'hr.manage'));
        self::assertFalse(CompanyPermissionMap::allows('sales_manager', 'hr.manage'));
    }

    public function test_barcode_crud_is_granted_only_to_configured_operational_roles(): void
    {
        self::assertTrue(CompanyPermissionMap::allows('warehouse_hod', 'inventory.barcode.manage'));
        self::assertTrue(CompanyPermissionMap::allows('warehouse_manager', 'inventory.barcode.manage'));
        self::assertTrue(CompanyPermissionMap::allows('purchasing_staff', 'inventory.barcode.manage'));
        self::assertTrue(CompanyPermissionMap::allows('merchandising_hod', 'inventory.barcode.manage'));
        self::assertFalse(CompanyPermissionMap::allows('warehouse_staff', 'inventory.barcode.manage'));
        self::assertFalse(CompanyPermissionMap::allows('viewer', 'inventory.barcode.manage'));
    }

    public function test_product_pricing_requires_sales_or_merchandising_management_permission(): void
    {
        self::assertTrue(CompanyPermissionMap::allows('sales_manager', 'sales.pricing.manage'));
        self::assertTrue(CompanyPermissionMap::allows('merchandising_manager', 'merchandising.manage'));
        self::assertFalse(CompanyPermissionMap::allows('warehouse_manager', 'sales.pricing.manage'));
        self::assertFalse(CompanyPermissionMap::allows('purchasing_staff', 'sales.pricing.manage'));
    }
}
