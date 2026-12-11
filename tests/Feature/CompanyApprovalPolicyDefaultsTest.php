<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Services\CompanyApprovalPolicyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CompanyApprovalPolicyDefaultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_native_draft_and_request_workflows_do_not_receive_a_second_generic_create_approval(): void
    {
        $company = Company::create(['name' => 'Approval Defaults Co', 'is_active' => true]);
        $service = app(CompanyApprovalPolicyService::class);
        $service->ensureDefaults((int) $company->id);

        $nativeDraftCreates = [
            ['finance', 'overview'],
            ['hr', 'leave'],
            ['payroll', 'runs'],
            ['sales', 'orders'],
            ['procurement', 'orders'],
            ['inventory', 'counts'],
        ];

        foreach ($nativeDraftCreates as [$module, $submodule]) {
            $row = DB::table('company_approval_policies')
                ->where('company_id', $company->id)
                ->where('module_key', $module)
                ->where('submodule_key', $submodule)
                ->where('action_key', 'create')
                ->first();

            self::assertNotNull($row);
            self::assertFalse((bool) $row->approval_required, $module . '.' . $submodule . ' uses its native HOD workflow.');
        }

        $employeeCreate = DB::table('company_approval_policies')
            ->where('company_id', $company->id)
            ->where('module_key', 'hr')
            ->where('submodule_key', 'people')
            ->where('action_key', 'create')
            ->first();

        self::assertNotNull($employeeCreate);
        self::assertTrue((bool) $employeeCreate->approval_required);
    }

    public function test_approval_defaults_only_reference_modules_in_the_executable_catalogue(): void
    {
        $company = Company::create(['name' => 'Approval Catalogue Co', 'is_active' => true]);
        app(CompanyApprovalPolicyService::class)->ensureDefaults((int) $company->id);

        self::assertDatabaseMissing('company_approval_policies', [
            'company_id' => $company->id,
            'module_key' => 'merchandising',
            'submodule_key' => 'products',
            'action_key' => 'update',
        ]);
    }

    public function test_merchandising_campaign_creation_uses_its_department_approval_policy(): void
    {
        $company = Company::create(['name' => 'Merchandising Approval Policy Co', 'is_active' => true]);
        app(CompanyApprovalPolicyService::class)->ensureDefaults((int) $company->id);

        $row = DB::table('company_approval_policies')
            ->where('company_id', $company->id)
            ->where('module_key', 'merchandising')
            ->where('submodule_key', 'campaigns')
            ->where('action_key', 'create')
            ->first();

        self::assertNotNull($row);
        self::assertTrue((bool) $row->approval_required);
        self::assertContains('merchandising_hod', json_decode((string) $row->approver_role_codes, true) ?: []);
    }

    public function test_hr_employee_updates_remain_approval_gated_by_default(): void
    {
        $company = Company::create(['name' => 'Approval Update Co', 'is_active' => true]);
        app(CompanyApprovalPolicyService::class)->ensureDefaults((int) $company->id);

        $row = DB::table('company_approval_policies')
            ->where('company_id', $company->id)
            ->where('module_key', 'hr')
            ->where('submodule_key', 'people')
            ->where('action_key', 'update')
            ->first();

        self::assertNotNull($row);
        self::assertTrue((bool) $row->approval_required);
    }
}
