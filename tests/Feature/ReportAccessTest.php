<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ReportAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_sensitive_finance_and_payroll_reports_require_authorized_roles_for_page_and_export(): void
    {
        $company=Company::create(['name'=>'Report Security Co','is_active'=>true]);
        $viewer=$this->member($company,'employee','report-viewer');
        $accountant=$this->member($company,'accountant','report-accountant');

        $this->actingAs($viewer)->withSession($this->sessionData($company))
            ->get(route('reports.index'))->assertForbidden();
        $this->actingAs($viewer)->withSession($this->sessionData($company))
            ->get(route('reports.export'))->assertForbidden();

        $this->actingAs($accountant)->withSession($this->sessionData($company))
            ->get(route('reports.index'))->assertOk()->assertSee('Reports & analytics', false);
        $this->actingAs($accountant)->withSession($this->sessionData($company))
            ->get(route('reports.export'))->assertOk()->assertHeader('content-type','text/csv; charset=UTF-8');
    }

    private function member(Company $company,string $role,string $label): User
    {
        $user=User::create(['name'=>$label,'email'=>$label.'-'.uniqid().'@example.test','password'=>'password']);
        $user->forceFill(['mfa_enabled_at'=>now(),'mfa_secret'=>'test-encrypted-secret'])->save();
        $user->companies()->attach($company->id,['role_code'=>$role,'is_active'=>true]);
        return $user;
    }

    private function sessionData(Company $company): array
    {
        return ['active_company_id'=>$company->id, 'mfa_verified_user_id'=>auth()->id()];
    }
}
