<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayrollLedgerPoster;
use App\Services\PngPayrollCalculator;
use App\Services\PngPayrollWithholdingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PayrollFortnightWithholdingTest extends TestCase
{
    use RefreshDatabase;

    public function test_second_week_withholds_only_the_difference_to_aggregate_fortnight_tax(): void
    {
        $company = Company::create(['name' => 'Fortnight Withholding Co', 'is_active' => true]);
        $user = $this->user('fortnight-withholding');
        $employee = $this->employee($company, 'EMP-WEEKLY-001', 'weekly');
        $calculator = app(PngPayrollCalculator::class);

        $firstTax = $calculator->salaryAndWagesTax(1000, 'resident', true, 0, 7);
        $firstRun = $this->makePayrollRun($company, $user, 'PAY-WEEK-1', '2026-12-01', '2026-12-07', 'weekly');
        $firstLine = $this->line($firstRun, $employee, 1000, $firstTax);
        $firstLine->withholdingPeriods()->create([
            'withholding_period_start' => '2026-12-01',
            'withholding_period_end' => '2026-12-14',
            'coverage_start' => '2026-12-01',
            'coverage_end' => '2026-12-07',
            'taxable_gross' => 1000,
            'tax_deduction' => $firstTax,
            'tax_rule_version' => PngPayrollCalculator::VERSION,
        ]);

        $result = app(PngPayrollWithholdingService::class)->calculateIncremental(
            $employee,
            (int) $company->id,
            '2026-12-01',
            '2026-12-14',
            '2026-12-08',
            '2026-12-14',
            1000,
            $calculator
        );

        $aggregateTax = $calculator->salaryAndWagesTax(2000, 'resident', true, 0, 14);
        self::assertEquals(14, $result['period_days']);
        self::assertEqualsWithDelta(2000, $result['taxable_gross'], 0.001);
        self::assertEqualsWithDelta($firstTax, $result['prior_tax_withheld'], 0.001);
        self::assertEqualsWithDelta($aggregateTax, $firstTax + $result['tax_deduction'], 0.001);
        self::assertEqualsWithDelta($aggregateTax - $firstTax, $result['tax_deduction'], 0.001);
    }

    public function test_supplementary_run_adds_taxable_payment_without_repeating_base_salary(): void
    {
        $company = Company::create(['name' => 'Supplementary Payroll Co', 'is_active' => true]);
        $manager = $this->companyMember($company, 'payroll_manager', 'supplementary-manager');
        $employee = $this->employee($company, 'EMP-FORTNIGHT-001', 'fortnightly');
        $calculator = app(PngPayrollCalculator::class);
        $priorTax = $calculator->salaryAndWagesTax(3000, 'resident', true, 0, 14);

        $priorRun = $this->makePayrollRun($company, $manager, 'PAY-REGULAR-001', '2026-12-01', '2026-12-14', 'fortnightly');
        $priorLine = $this->line($priorRun, $employee, 3000, $priorTax);
        $priorLine->withholdingPeriods()->create([
            'withholding_period_start' => '2026-12-01',
            'withholding_period_end' => '2026-12-14',
            'coverage_start' => '2026-12-01',
            'coverage_end' => '2026-12-14',
            'taxable_gross' => 3000,
            'tax_deduction' => $priorTax,
            'tax_rule_version' => PngPayrollCalculator::VERSION,
        ]);

        $this->actingAs($manager)->withSession($this->sessionData($company))
            ->post(route('payroll.store'), [
                'run_type' => 'supplementary',
                'period_start' => '2026-12-05',
                'period_end' => '2026-12-05',
                'payment_date' => '2026-12-05',
                'pay_frequency' => 'fortnightly',
                'withholding_period_start' => '2026-12-01',
                'taxable_earnings' => [
                    $employee->id => ['bonus' => '500.00'],
                ],
            ])->assertRedirect()->assertSessionHasNoErrors();

        $supplementaryRun = PayrollRun::query()
            ->where('company_id', $company->id)
            ->where('run_type', 'supplementary')
            ->whereDate('period_start', '2026-12-05')
            ->firstOrFail();
        $line = $supplementaryRun->lines()->where('employee_id', $employee->id)->firstOrFail();

        $expectedAggregateTax = $calculator->salaryAndWagesTax(3500, 'resident', true, 0, 14);
        self::assertSame('0.00', (string) $line->base_pay);
        self::assertSame('500.00', (string) $line->gross_pay);
        self::assertSame('500.00', (string) $line->taxable_gross);
        self::assertEqualsWithDelta($expectedAggregateTax - $priorTax, (float) $line->tax_deduction, 0.001);
        $this->assertDatabaseHas('payroll_line_withholding_periods', [
            'payroll_line_id' => $line->id,
            'withholding_period_start' => '2026-12-01',
            'withholding_period_end' => '2026-12-14',
            'taxable_gross' => '500.00',
        ]);

        // A second supplementary payment may share the exact same payroll
        // dates; only regular runs occupy the unique regular-period slot.
        $secondManager = $this->companyMember($company, 'payroll_manager', 'supplementary-manager-two');
        $this->actingAs($secondManager)->withSession($this->sessionData($company))
            ->post(route('payroll.store'), [
                'run_type' => 'supplementary',
                'period_start' => '2026-12-05',
                'period_end' => '2026-12-05',
                'payment_date' => '2026-12-05',
                'pay_frequency' => 'fortnightly',
                'withholding_period_start' => '2026-12-01',
                'taxable_earnings' => [
                    $employee->id => ['commission' => '100.00'],
                ],
            ])->assertRedirect()->assertSessionHasNoErrors();

        self::assertSame(2, PayrollRun::query()
            ->where('company_id', $company->id)
            ->where('run_type', 'supplementary')
            ->whereDate('period_start', '2026-12-05')
            ->count());
    }

    public function test_negative_paye_adjustment_posts_as_a_debit_and_keeps_the_journal_balanced(): void
    {
        $company = Company::create(['name' => 'PAYE Refund Ledger Co', 'is_active' => true]);
        $user = $this->user('paye-refund-approver');
        $employee = $this->employee($company, 'EMP-PAYE-REFUND', 'fortnightly');
        $run = $this->makePayrollRun($company, $user, 'PAY-REFUND-001', '2026-12-01', '2026-12-14', 'fortnightly');
        $line = $this->line($run, $employee, 1000, -100);

        app(PayrollLedgerPoster::class)->post($run, $user->id);

        $payeAccountId = DB::table('accounts')
            ->where('company_id', $company->id)
            ->where('account_code', '2200')
            ->value('id');
        $payeJournalLine = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.company_id', $company->id)
            ->where('journal_entries.source', 'payroll_run')
            ->where('journal_lines.account_id', $payeAccountId)
            ->first();

        self::assertNotNull($payeJournalLine);
        self::assertEqualsWithDelta(100, (float) $payeJournalLine->debit, 0.001);
        self::assertEqualsWithDelta(0, (float) $payeJournalLine->credit, 0.001);
        self::assertEqualsWithDelta(0, (float) DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.company_id', $company->id)
            ->where('journal_entries.source', 'payroll_run')
            ->selectRaw('ROUND(SUM(debit) - SUM(credit), 2) as difference')
            ->value('difference'), 0.001);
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

    private function user(string $label): User
    {
        return User::create([
            'name' => $label,
            'email' => $label . '-' . uniqid() . '@example.test',
            'password' => 'password',
        ]);
    }

    private function companyMember(Company $company, string $role, string $label): User
    {
        $user = $this->user($label);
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

    private function makePayrollRun(
        Company $company,
        User $creator,
        string $number,
        string $start,
        string $end,
        string $frequency
    ): PayrollRun {
        return PayrollRun::create([
            'company_id' => $company->id,
            'run_number' => $number,
            'period_start' => $start,
            'period_end' => $end,
            'payment_date' => $end,
            'status' => 'approved',
            'currency' => 'PGK',
            'created_by' => $creator->id,
            'approved_by' => $creator->id,
            'approved_at' => now(),
            'pay_frequency' => $frequency,
            'run_type' => 'regular',
            'regular_period_key' => 'regular',
            'statutory_rule_version' => PngPayrollCalculator::VERSION,
        ]);
    }

    private function line(PayrollRun $run, Employee $employee, float $gross, float $tax): PayrollLine
    {
        return PayrollLine::create([
            'payroll_run_id' => $run->id,
            'employee_id' => $employee->id,
            'base_pay' => $gross,
            'allowances' => 0,
            'other_taxable_earnings' => 0,
            'gross_pay' => $gross,
            'taxable_gross' => $gross,
            'tax_deduction' => $tax,
            'employee_super' => 0,
            'employer_super' => 0,
            'net_pay' => round($gross - $tax, 2),
            'tax_rule_version' => PngPayrollCalculator::VERSION,
        ]);
    }

    private function sessionData(Company $company): array
    {
        return [
            'active_company_id' => $company->id,
            'mfa_verified_user_id' => auth()->id(),
        ];
    }
}
