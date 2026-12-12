<?php

namespace Tests\Unit;

use App\Support\CompanyDepartmentCatalog;
use App\Support\CompanyPermissionMap;
use PHPUnit\Framework\TestCase;

final class CompanyDepartmentCatalogTest extends TestCase
{
    public function test_payroll_is_an_organisational_function_of_finance(): void
    {
        self::assertSame('finance', CompanyDepartmentCatalog::departmentForRole('payroll_hod'));
        self::assertSame('finance', CompanyDepartmentCatalog::departmentForRole('payroll_manager'));
        self::assertSame('finance', CompanyDepartmentCatalog::departmentForRole('payroll_staff'));
        self::assertSame('finance', CompanyDepartmentCatalog::normaliseLegacy('Payroll'));
        self::assertContains('payroll', CompanyDepartmentCatalog::all()['finance']['modules']);
    }

    public function test_departments_have_independent_hod_manager_and_staff_role_profiles(): void
    {
        $expected = [
            'it' => ['it_hod', 'it_manager', 'it_staff'],
            'audit' => ['audit_hod', 'audit_manager', 'audit_staff'],
            'marketing' => ['marketing_hod', 'marketing_manager', 'marketing_staff'],
            'retail' => ['retail_hod', 'retail_manager', 'retail_staff'],
            'logistics' => ['logistics_hod', 'logistics_manager', 'logistics_staff'],
        ];

        foreach ($expected as $department => $roles) {
            foreach ($roles as $role) {
                self::assertSame($department, CompanyDepartmentCatalog::departmentForRole($role), $role);
                self::assertArrayHasKey($role, CompanyPermissionMap::matrix(), $role);
            }
        }
    }

    public function test_department_modules_are_separate_from_department_ownership(): void
    {
        self::assertSame(['finance', 'payroll'], CompanyDepartmentCatalog::all()['finance']['modules']);
        self::assertSame(['sales'], CompanyDepartmentCatalog::all()['retail']['modules']);
        self::assertSame(['merchandising'], CompanyDepartmentCatalog::all()['marketing']['modules']);
        self::assertSame(['inventory', 'procurement', 'sales'], CompanyDepartmentCatalog::all()['logistics']['modules']);
    }

    public function test_legacy_payroll_and_warehouse_department_labels_normalise_to_the_new_structure(): void
    {
        self::assertSame('finance', CompanyDepartmentCatalog::normaliseLegacy('Payroll'));
        self::assertSame('logistics', CompanyDepartmentCatalog::normaliseLegacy('Warehouse'));
        self::assertSame('marketing', CompanyDepartmentCatalog::normaliseLegacy('Merchandising'));
        self::assertSame('retail', CompanyDepartmentCatalog::normaliseLegacy('Store Operations'));
    }
}
