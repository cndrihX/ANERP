<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\LeaveApplication;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PayrollAccessAndPeriodTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_members_without_hr_or_payroll_roles_cannot_view_staff_or_payroll_records(): void
    {
        [$company, $employeeUser, $payrollManager, $employee, $run, $line] = $this->fixture();

        $this->actingAs($employeeUser)->withSession($this->sessionData($company))
            ->get(route('hr.index'))->assertForbidden();
        $this->actingAs($employeeUser)->withSession($this->sessionData($company))
            ->get(route('payroll.index'))->assertForbidden();
        $this->actingAs($employeeUser)->withSession($this->sessionData($company))
            ->get(route('payroll.payslip', $line->id))->assertForbidden();

        $this->actingAs($payrollManager)->withSession($this->sessionData($company))
            ->get(route('hr.index'))->assertOk();
        $this->actingAs($payrollManager)->withSession($this->sessionData($company))
            ->get(route('payroll.index'))->assertOk();
        $this->actingAs($payrollManager)->withSession($this->sessionData($company))
            ->get(route('payroll.payslip', $line->id))->assertOk();
    }

    public function test_employee_self_service_leave_can_only_target_the_linked_employee_record(): void
    {
        [$company, $employeeUser, $payrollManager, $employee] = $this->fixture();
        $otherEmployee = Employee::create([
            'company_id' => $company->id, 'employee_number' => 'EMP-OTHER',
            'first_name' => 'Other', 'last_name' => 'Employee', 'status' => 'active',
            'base_salary' => 1000, 'pay_frequency' => 'monthly', 'tax_residency' => 'resident',
        ]);
        $leaveType = LeaveType::create([
            'company_id' => $company->id, 'code' => 'ANNUAL', 'name' => 'Annual leave',
            'annual_entitlement' => 20, 'requires_approval' => true, 'is_paid' => true, 'is_active' => true,
        ]);

        $this->actingAs($employeeUser)->withSession($this->sessionData($company))
            ->post(route('hr.leave.store'), [
                'employee_id' => $otherEmployee->id, 'leave_type_id' => $leaveType->id,
                'start_date' => '2026-12-10', 'end_date' => '2026-12-11', 'days' => 2,
                'reason' => 'Not my record',
            ])->assertForbidden();

        $this->actingAs($employeeUser)->withSession($this->sessionData($company))
            ->post(route('hr.leave.store'), [
                'employee_id' => $employee->id, 'leave_type_id' => $leaveType->id,
                'start_date' => '2026-12-10', 'end_date' => '2026-12-11', 'days' => 2,
                'reason' => 'Personal leave',
            ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leave_applications', [
            'company_id' => $company->id, 'employee_id' => $employee->id, 'created_by' => $employeeUser->id,
        ]);
        $this->assertDatabaseMissing('leave_applications', [
            'company_id' => $company->id, 'employee_id' => $otherEmployee->id,
        ]);
        $this->actingAs($employeeUser)->withSession($this->sessionData($company))
            ->post(route('hr.leave.store'), [
                'employee_id' => $employee->id, 'leave_type_id' => $leaveType->id,
                'start_date' => '2026-12-11', 'end_date' => '2026-12-12', 'days' => 2,
                'reason' => 'Overlapping leave request',
            ])->assertSessionHasErrors('start_date');
        self::assertSame(1, LeaveApplication::where('company_id', $company->id)->count());
    }

    public function test_payroll_excludes_employees_outside_period_and_prorates_partial_employment(): void
    {
        $company = Company::create(['name' => 'Payroll Period Co', 'is_active' => true]);
        $manager = $this->member($company, 'payroll_manager', 'pay-period-manager');
        $approver = $this->member($company, 'hr_payroll_hod', 'pay-period-hod-approver');

        $partialStart = Employee::create([
            'company_id' => $company->id, 'employee_number' => 'EMP-START',
            'first_name' => 'Partial', 'last_name' => 'Start', 'status' => 'active',
            'hire_date' => '2026-11-19', 'base_salary' => 3000, 'pay_frequency' => 'monthly',
            'tax_residency' => 'resident', 'employment_declaration_received' => true,
            'annual_dependant_tax_credit' => 0, 'superannuation_opt_in' => false,
            'superannuation_exempt' => false,
        ]);
        Employee::create([
            'company_id' => $company->id, 'employee_number' => 'EMP-FUTURE',
            'first_name' => 'Future', 'last_name' => 'Hire', 'status' => 'active',
            'hire_date' => '2026-12-01', 'base_salary' => 3000, 'pay_frequency' => 'monthly',
            'tax_residency' => 'resident', 'employment_declaration_received' => true,
        ]);
        Employee::create([
            'company_id' => $company->id, 'employee_number' => 'EMP-PAST',
            'first_name' => 'Past', 'last_name' => 'Leaver', 'status' => 'active',
            'hire_date' => '2025-01-01', 'termination_date' => '2026-10-31',
            'base_salary' => 3000, 'pay_frequency' => 'monthly', 'tax_residency' => 'resident',
            'employment_declaration_received' => true,
        ]);
        $partialEnd = Employee::create([
            'company_id' => $company->id, 'employee_number' => 'EMP-END',
            'first_name' => 'Partial', 'last_name' => 'End', 'status' => 'active',
            'hire_date' => '2025-01-01', 'termination_date' => '2026-11-10',
            'base_salary' => 3000, 'pay_frequency' => 'monthly', 'tax_residency' => 'resident',
            'employment_declaration_received' => true, 'annual_dependant_tax_credit' => 0,
        ]);

        $this->actingAs($manager)->withSession($this->sessionData($company))
            ->post(route('payroll.store'), [
                'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
                'payment_date' => '2026-12-01', 'pay_frequency' => 'monthly',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($manager)->withSession($this->sessionData($company))
            ->post(route('payroll.store'), [
                'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
                'payment_date' => '2026-12-01', 'pay_frequency' => 'monthly',
            ])->assertSessionHasErrors('period_start');

        $run = PayrollRun::where('company_id', $company->id)->firstOrFail();
        self::assertSame(2, $run->lines()->count());
        $this->assertDatabaseHas('payroll_lines', [
            'payroll_run_id' => $run->id, 'employee_id' => $partialStart->id, 'base_pay' => '1200.00', 'gross_pay' => '1200.00',
        ]);
        $this->assertDatabaseHas('payroll_lines', [
            'payroll_run_id' => $run->id, 'employee_id' => $partialEnd->id, 'base_pay' => '1000.00', 'gross_pay' => '1000.00',
        ]);

        $this->actingAs($manager)->withSession($this->sessionData($company))
            ->post(route('payroll.approve', $run->id))->assertForbidden();
        $this->actingAs($approver)->withSession($this->sessionData($company))
            ->post(route('payroll.approve', $run->id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payroll_runs', ['id'=>$run->id,'status'=>'approved']);

    }


    public function test_hr_employee_creation_persists_only_a_valid_company_member_login_link(): void
    {
        $company=Company::create(['name'=>'Employee Link Co','is_active'=>true]);
        $hr=$this->member($company,'hr_hod','employee-link-hr');
        $linked=$this->member($company,'employee','employee-link-user');
        $foreignCompany=Company::create(['name'=>'Foreign Link Co','is_active'=>true]);
        $foreignUser=$this->member($foreignCompany,'employee','foreign-link-user');

        $base=[
            'employee_number'=>'EMP-LINK-CREATE','first_name'=>'Linked','last_name'=>'Person',
            'department_code'=>'hr','company_role_code'=>'employee',
            'base_salary'=>2500,'pay_frequency'=>'monthly','tax_residency'=>'resident',
            'user_id'=>$foreignUser->id,
        ];
        $this->actingAs($hr)->withSession($this->sessionData($company))
            ->post(route('hr.employees.store'),$base)->assertSessionHasErrors('user_id');

        $base['employee_number']='EMP-LINK-CREATE-2';
        $base['user_id']=$linked->id;
        $this->actingAs($hr)->withSession($this->sessionData($company))
            ->post(route('hr.employees.store'),$base)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employees',[
            'company_id'=>$company->id,'employee_number'=>'EMP-LINK-CREATE-2','user_id'=>$linked->id,
        ]);

        $base['employee_number']='EMP-LINK-CREATE-3';
        $this->actingAs($hr)->withSession($this->sessionData($company))
            ->post(route('hr.employees.store'),$base)->assertSessionHasErrors('user_id');
    }

    public function test_employee_self_service_leave_is_limited_to_the_employee_linked_to_the_login(): void
    {
        [$company, $employeeUser, $payrollManager, $employee] = $this->fixture();
        $otherEmployee = Employee::create([
            'company_id' => $company->id, 'employee_number' => 'EMP-OTHER-LINK',
            'first_name' => 'Other', 'last_name' => 'Employee', 'status' => 'active',
            'base_salary' => 1000, 'pay_frequency' => 'monthly', 'tax_residency' => 'resident',
        ]);
        $leaveType = LeaveType::create([
            'company_id' => $company->id, 'code' => 'ANNUAL-LINK', 'name' => 'Annual leave',
            'annual_entitlement' => 20, 'requires_approval' => true, 'is_paid' => true, 'is_active' => true,
        ]);

        $payload = [
            'leave_type_id' => $leaveType->id, 'start_date' => '2026-12-10',
            'end_date' => '2026-12-11', 'days' => 2, 'reason' => 'Personal leave',
        ];

        $this->actingAs($employeeUser)->withSession($this->sessionData($company))
            ->post(route('hr.leave.store'), array_merge($payload, ['employee_id' => $otherEmployee->id]))
            ->assertForbidden();

        $this->actingAs($employeeUser)->withSession($this->sessionData($company))
            ->post(route('hr.leave.store'), array_merge($payload, ['employee_id' => $employee->id]))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('leave_applications', [
            'company_id' => $company->id, 'employee_id' => $employee->id,
            'created_by' => $employeeUser->id, 'status' => 'pending',
        ]);

        $this->actingAs($employeeUser)->withSession($this->sessionData($company))
            ->post(route('hr.leave.store'), array_merge($payload, [
                'employee_id' => $employee->id, 'start_date' => '2026-12-11',
                'end_date' => '2026-12-12', 'reason' => 'Overlapping request',
            ]))->assertSessionHasErrors('start_date');

        self::assertSame(1, LeaveApplication::where('company_id', $company->id)->count());
    }

    private function fixture(): array
    {
        $company = Company::create(['name' => 'HR Access Co', 'is_active' => true]);
        $employeeUser = $this->member($company, 'employee', 'hr-access-employee');
        $payrollManager = $this->member($company, 'payroll_manager', 'hr-access-payroll');
        $employee = Employee::create([
            'company_id' => $company->id, 'user_id' => $employeeUser->id,
            'employee_number' => 'EMP-LINKED', 'first_name' => 'Linked', 'last_name' => 'Employee',
            'status' => 'active', 'hire_date' => '2025-01-01', 'base_salary' => 3000,
            'pay_frequency' => 'monthly', 'tax_residency' => 'resident',
            'employment_declaration_received' => true, 'annual_dependant_tax_credit' => 0,
        ]);
        $run = PayrollRun::create([
            'company_id' => $company->id, 'run_number' => 'PAY-ACCESS-001',
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'payment_date' => '2026-12-01', 'status' => 'approved', 'currency' => 'PGK',
            'created_by' => $payrollManager->id, 'approved_by' => $employeeUser->id, 'approved_at' => now(),
            'pay_frequency' => 'monthly', 'statutory_rule_version' => 'PNG-ITA-2025-2026.1',
        ]);
        $line = PayrollLine::create([
            'payroll_run_id' => $run->id, 'employee_id' => $employee->id,
            'base_pay' => 3000, 'allowances' => 0, 'gross_pay' => 3000, 'taxable_gross' => 3000,
            'tax_deduction' => 0, 'employee_super' => 0, 'employer_super' => 0, 'net_pay' => 3000,
            'tax_rule_version' => 'PNG-ITA-2025-2026.1',
        ]);

        return [$company, $employeeUser, $payrollManager, $employee, $run, $line];
    }

    private function member(Company $company, string $role, string $label): User
    {
        $user = User::create([
            'name' => $label, 'email' => $label.'-'.uniqid().'@example.test', 'password' => 'password',
        ]);
        $user->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'test-encrypted-secret'])->save();
        $user->companies()->attach($company->id, ['role_code' => $role, 'is_active' => true]);
        return $user;
    }

    private function sessionData(Company $company): array
    {
        return ['active_company_id' => $company->id, 'mfa_verified_user_id' => auth()->id()];
    }
}
