<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Support\CompanyRoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DefaultOperationalCrudScopesTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_hod_roles_receive_the_specific_crud_rights_required_by_posting_controllers(): void
    {
        $company = Company::create(['name' => 'Default CRUD Scope Test', 'is_active' => true]);

        $finance = CompanyRoleService::effectivePermissions((int) $company->id, 'finance_hod');
        foreach ([
            'crud.finance.journals.read',
            'crud.finance.journals.create',
            'crud.finance.journals.update',
            'crud.finance.bills.update',
            'crud.finance.invoices.update',
        ] as $permission) {
            self::assertContains($permission, $finance, 'Finance HOD missing ' . $permission);
        }

        $payroll = CompanyRoleService::effectivePermissions((int) $company->id, 'payroll_hod');
        self::assertContains('crud.payroll.runs.read', $payroll);
        self::assertContains('crud.payroll.runs.create', $payroll);
        self::assertContains('crud.payroll.runs.update', $payroll);

        $combined = CompanyRoleService::effectivePermissions((int) $company->id, 'hr_payroll_hod');
        self::assertContains('crud.payroll.runs.update', $combined);
    }
}
