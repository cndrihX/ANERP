<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PngPayrollCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PayrollAdditionalTaxableEarningsTest extends TestCase
{
    use RefreshDatabase;

    public function test_itemized_taxable_earnings_are_stored_and_aggregated_with_base_pay_before_paye(): void
    {
        $company = Company::create(['name' => 'Taxable Earnings Co', 'is_active' => true]);
        $payrollManager = $this->member($company, 'payroll_manager', 'taxable-earnings-manager');
        $employee = Employee::create([
            'company_id' => $company->id,
            'employee_number' => 'EMP-EARNINGS-001',
            'first_name' => 'Test',
            'last_name' => 'Employee',
            'status' => 'active',
            'hire_date' => '2025-01-01',
            'base_salary' => 3000,
            'pay_frequency' => 'monthly',
            'tax_residency' => 'resident',
            'employment_declaration_received' => true,
            'annual_dependant_tax_credit' => 0,
            'superannuation_opt_in' => false,
            'superannuation_exempt' => false,
        ]);

        $this->actingAs($payrollManager)->withSession($this->sessionData($company))
            ->post(route('payroll.store'), [
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'payment_date' => '2027-01-05',
                'pay_frequency' => 'monthly',
                'taxable_earnings' => [
                    $employee->id => [
                        'allowance' => '150.00',
                        'overtime' => '75.00',
                        'bonus' => '250.00',
                        'commission' => '50.00',
                        'stipend' => '25.00',
                        'other_taxable' => '100.00',
                    ],
                ],
            ])->assertRedirect()->assertSessionHasNoErrors();

        $run = PayrollRun::where('company_id', $company->id)
            ->whereDate('period_start', '2026-12-01')
            ->firstOrFail();
        $line = $run->lines()->where('employee_id', $employee->id)->firstOrFail();

        self::assertSame('3000.00', (string) $line->base_pay);
        self::assertSame('150.00', (string) $line->allowances);
        self::assertSame('500.00', (string) $line->other_taxable_earnings);
        self::assertSame('3650.00', (string) $line->gross_pay);
        self::assertSame('3650.00', (string) $line->taxable_gross);

        $expectedTax = app(PngPayrollCalculator::class)->salaryAndWagesTax(
            3650,
            'resident',
            true,
            0,
            31
        );
        self::assertEqualsWithDelta($expectedTax, (float) $line->tax_deduction, 0.001);
        self::assertGreaterThan(
            app(PngPayrollCalculator::class)->salaryAndWagesTax(3000, 'resident', true, 0, 31),
            (float) $line->tax_deduction
        );

        $this->assertDatabaseCount('payroll_line_taxable_earnings', 6);
        $this->assertDatabaseHas('payroll_line_taxable_earnings', [
            'payroll_line_id' => $line->id,
            'component_code' => 'allowance',
            'amount' => '150.00',
            'tax_treatment' => 'included_in_swt',
        ]);
        $this->assertDatabaseHas('payroll_line_taxable_earnings', [
            'payroll_line_id' => $line->id,
            'component_code' => 'bonus',
            'amount' => '250.00',
            'tax_treatment' => 'included_in_swt',
        ]);
    }

    public function test_additional_earnings_for_employee_outside_selected_pay_frequency_are_rejected(): void
    {
        $company = Company::create(['name' => 'Payroll Scope Co', 'is_active' => true]);
        $payrollManager = $this->member($company, 'payroll_manager', 'payroll-scope-manager');
        $monthlyEmployee = $this->employee($company, 'EMP-MONTHLY', 'monthly');
        $weeklyEmployee = $this->employee($company, 'EMP-WEEKLY', 'weekly');

        $this->actingAs($payrollManager)->withSession($this->sessionData($company))
            ->post(route('payroll.store'), [
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'payment_date' => '2027-01-05',
                'pay_frequency' => 'monthly',
                'taxable_earnings' => [
                    $monthlyEmployee->id => ['allowance' => '0.00'],
                    $weeklyEmployee->id => ['bonus' => '125.00'],
                ],
            ])->assertSessionHasErrors("taxable_earnings.{$weeklyEmployee->id}");

        self::assertDatabaseMissing('payroll_runs', [
            'company_id' => $company->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'pay_frequency' => 'monthly',
        ]);
    }

    public function test_negative_additional_taxable_earnings_are_rejected(): void
    {
        $company = Company::create(['name' => 'Payroll Validation Co', 'is_active' => true]);
        $payrollManager = $this->member($company, 'payroll_manager', 'payroll-validation-manager');
        $employee = $this->employee($company, 'EMP-VALIDATION', 'monthly');

        $this->actingAs($payrollManager)->withSession($this->sessionData($company))
            ->post(route('payroll.store'), [
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'pay_frequency' => 'monthly',
                'taxable_earnings' => [
                    $employee->id => ['allowance' => '-0.01'],
                ],
            ])->assertSessionHasErrors("taxable_earnings.{$employee->id}.allowance");

        self::assertDatabaseCount('payroll_runs', 0);
    }

    private function employee(Company $company, string $number, string $frequency): Employee
    {
        return Employee::create([
            'company_id' => $company->id,
            'employee_number' => $number,
            'first_name' => 'Test',
            'last_name' => 'Employee',
            'status' => 'active',
            'hire_date' => '2025-01-01',
            'base_salary' => 3000,
            'pay_frequency' => $frequency,
            'tax_residency' => 'resident',
            'employment_declaration_received' => true,
            'annual_dependant_tax_credit' => 0,
            'superannuation_opt_in' => false,
            'superannuation_exempt' => false,
        ]);
    }

    private function member(Company $company, string $role, string $label): User
    {
        $user = User::create([
            'name' => $label,
            'email' => $label . '-' . uniqid() . '@example.test',
            'password' => 'password',
        ]);
        $user->forceFill([
            'mfa_enabled_at' => now(),
            'mfa_secret' => 'test-encrypted-secret',
        ])->save();
        $user->companies()->attach($company->id, [
            'role_code' => $role,
            'is_active' => true,
        ]);

        return $user;
    }

    private function sessionData(Company $company): array
    {
        return [
            'active_company_id' => $company->id,
            'mfa_verified_user_id' => auth()->id(),
        ];
    }
}
