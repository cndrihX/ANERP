<?php

namespace Tests\Feature;

use App\Http\Controllers\PayrollController;
use App\Models\Company;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayrollLedgerPoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class PayrollApprovalCrudPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_payroll_approval_cannot_bypass_payroll_runs_update_permission(): void
    {
        $company = Company::create(['name' => 'Payroll CRUD Permission Test', 'is_active' => true]);
        $creator = $this->member($company, 'owner', 'payroll-creator-' . uniqid(), ['*']);
        $approver = $this->member(
            $company,
            'payroll_approver_without_crud',
            'payroll-approver-' . uniqid(),
            ['payroll.view', 'payroll.create', 'payroll.approve', 'crud.configured']
        );
        $run = PayrollRun::create([
            'company_id' => $company->id,
            'run_number' => 'QA-PAY-' . strtoupper(str()->random(8)),
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'payment_date' => now()->endOfMonth()->toDateString(),
            'status' => 'draft',
            'currency' => 'PGK',
            'created_by' => $creator->id,
        ]);

        $request = Request::create('/payroll/' . $run->id . '/approve', 'POST');
        $request->attributes->set('activeCompany', $company);
        $request->setUserResolver(static fn () => $approver);
        $ledgerPoster = app(PayrollLedgerPoster::class);

        try {
            app(PayrollController::class)->approve($request, $run, $ledgerPoster);
            self::fail('Payroll approval bypassed crud.payroll.runs.update.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }

        $this->assertDatabaseHas('payroll_runs', [
            'id' => $run->id,
            'company_id' => $company->id,
            'status' => 'draft',
            'approved_by' => null,
        ]);
    }

    private function member(Company $company, string $roleCode, string $email, array $permissions): User
    {
        DB::table('company_roles')->insert([
            'company_id' => $company->id,
            'role_code' => $roleCode,
            'name' => $roleCode,
            'description' => 'Payroll approval permission test.',
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'is_system' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = User::create([
            'name' => $roleCode,
            'email' => $email . '@example.test',
            'password' => 'test-password',
        ]);
        $user->companies()->attach($company->id, ['role_code' => $roleCode, 'is_active' => true]);

        return $user;
    }
}
