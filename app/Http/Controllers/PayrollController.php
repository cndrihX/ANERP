<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollLine;
use App\Models\PayrollLineEarning;
use App\Models\PayrollRun;
use App\Services\PayrollLedgerPoster;
use App\Services\PngPayrollCalculator;
use App\Support\CompanyAuthorizer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PayrollController extends Controller
{
    private const TAXABLE_EARNING_COMPONENTS = [
        'allowance' => 'Taxable allowance',
        'overtime' => 'Overtime',
        'bonus' => 'Bonus',
        'commission' => 'Commission',
        'stipend' => 'Stipend',
        'other_taxable' => 'Other taxable employment income',
    ];

    public function index(Request $request)
    {
        CompanyAuthorizer::requirePermission($request, 'payroll.view');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $branchId = CompanyAuthorizer::activeBranchId($request);

        $runs = PayrollRun::with([
            'lines' => function ($query) use ($branchId) {
                if ($branchId !== null) {
                    $query->whereHas('employee', fn ($employee) => $employee->where('branch_id', $branchId));
                }
                $query->with('employee');
            },
            'lines.earnings',
        ])
            ->where('company_id', $companyId)
            ->when($branchId, fn ($query) => $query->whereHas(
                'lines.employee',
                fn ($employee) => $employee->where('branch_id', $branchId)
            ))
            ->latest()
            ->paginate(15);

        $employees = Employee::where('company_id', $companyId)
            ->where('status', 'active')
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->orderBy('last_name')
            ->get();

        return view('payroll.index', compact('runs', 'employees'));
    }

    public function store(Request $request, PngPayrollCalculator $calculator)
    {
        CompanyAuthorizer::requirePermission($request, 'payroll.create');
        $companyId = CompanyAuthorizer::activeCompanyId($request);

        $data = $request->validate([
            'period_start' => [
                'required',
                'date',
                Rule::unique('payroll_runs', 'period_start')->where(fn ($query) => $query
                    ->where('company_id', $companyId)
                    ->where('pay_frequency', $request->input('pay_frequency'))
                    ->where('period_end', $request->input('period_end'))),
            ],
            'period_end' => 'required|date|after_or_equal:period_start',
            'payment_date' => 'nullable|date',
            'pay_frequency' => 'required|in:weekly,fortnightly,monthly',
            'taxable_earnings' => ['sometimes', 'array'],
            'taxable_earnings.*' => ['array:allowance,overtime,bonus,commission,stipend,other_taxable'],
            'taxable_earnings.*.allowance' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'taxable_earnings.*.overtime' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'taxable_earnings.*.bonus' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'taxable_earnings.*.commission' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'taxable_earnings.*.stipend' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'taxable_earnings.*.other_taxable' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
        ]);

        $start = Carbon::parse($data['period_start'])->startOfDay();
        $end = Carbon::parse($data['period_end'])->startOfDay();
        $days = $start->diffInDays($end) + 1;

        if (($data['pay_frequency'] === 'weekly' && $days !== 7)
            || ($data['pay_frequency'] === 'fortnightly' && $days !== 14)
            || ($data['pay_frequency'] === 'monthly' && ($days < 28 || $days > 31))) {
            throw ValidationException::withMessages([
                'period_end' => 'The selected dates do not match the chosen weekly, fortnightly or monthly pay period.',
            ]);
        }

        $branchId = CompanyAuthorizer::activeBranchId($request);
        $employees = Employee::where('company_id', $companyId)
            ->where('status', 'active')
            ->where('pay_frequency', $data['pay_frequency'])
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->where(fn ($query) => $query->whereNull('hire_date')->orWhereDate('hire_date', '<=', $end))
            ->where(fn ($query) => $query->whereNull('termination_date')->orWhereDate('termination_date', '>=', $start))
            ->get();

        abort_if($employees->isEmpty(), 422, 'No active employees use this pay frequency.');

        // Validate and normalize the user-entered additions before opening the
        // transaction. Earnings for another company, branch or pay frequency
        // must not be silently dropped into this run.
        $normalizedEarnings = [];
        $eligibleEmployeeIds = $employees->modelKeys();

        foreach (($data['taxable_earnings'] ?? []) as $employeeId => $components) {
            $employeeEarnings = [];
            foreach (self::TAXABLE_EARNING_COMPONENTS as $componentCode => $description) {
                $amount = round((float) ($components[$componentCode] ?? 0), 2);
                if ($amount <= 0) {
                    continue;
                }

                $employeeEarnings[] = [
                    'component_code' => $componentCode,
                    'description' => $description,
                    'amount' => $amount,
                ];
            }

            if ($employeeEarnings === []) {
                continue;
            }

            if (!in_array((int) $employeeId, $eligibleEmployeeIds, true)) {
                throw ValidationException::withMessages([
                    "taxable_earnings.{$employeeId}" => 'Additional earnings can only be entered for an active employee in this company, branch and selected pay frequency.',
                ]);
            }

            $normalizedEarnings[(int) $employeeId] = $employeeEarnings;
        }

        $employerVoluntary = (bool) Company::whereKey($companyId)->value('superannuation_voluntary_participant');
        $companyHeadcount = Employee::where('company_id', $companyId)
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('hire_date')->orWhereDate('hire_date', '<=', $end))
            ->where(fn ($query) => $query->whereNull('termination_date')->orWhereDate('termination_date', '>=', $start))
            ->count();

        DB::transaction(function () use (
            $data,
            $employees,
            $normalizedEarnings,
            $companyId,
            $request,
            $calculator,
            $days,
            $start,
            $end,
            $companyHeadcount,
            $employerVoluntary
        ) {
            $run = PayrollRun::create([
                'company_id' => $companyId,
                'run_number' => 'PAY-' . now()->format('YmdHis'),
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
                'payment_date' => $data['payment_date'] ?? null,
                'created_by' => $request->user()->id,
                'currency' => 'PGK',
                'pay_frequency' => $data['pay_frequency'],
                'statutory_rule_version' => PngPayrollCalculator::VERSION,
            ]);

            foreach ($employees as $employee) {
                $employeeStart = $employee->hire_date && $employee->hire_date->gt($start)
                    ? $employee->hire_date->copy()
                    : $start->copy();
                $employeeEnd = $employee->termination_date && $employee->termination_date->lt($end)
                    ? $employee->termination_date->copy()
                    : $end->copy();
                $employeeDays = $employeeStart->diffInDays($employeeEnd) + 1;
                if ($employeeDays < 1) {
                    continue;
                }

                $base = round((float) $employee->base_salary * $employeeDays / $days, 2);
                $employeeEarnings = $normalizedEarnings[$employee->id] ?? [];
                $allowances = round((float) collect($employeeEarnings)
                    ->where('component_code', 'allowance')
                    ->sum('amount'), 2);
                $otherTaxableEarnings = round((float) collect($employeeEarnings)
                    ->where('component_code', '!=', 'allowance')
                    ->sum('amount'), 2);

                // All earnings entered for this payroll period are combined
                // with base pay before PAYE is calculated. This keeps the
                // taxable components of this run from being taxed in isolation.
                // It does not yet aggregate separate out-of-cycle payroll runs
                // or payments made under different runs in the same fortnight.
                $gross = round($base + $allowances + $otherTaxableEarnings, 2);
                $tax = $calculator->salaryAndWagesTax(
                    $gross,
                    $employee->tax_residency,
                    (bool) $employee->employment_declaration_received,
                    (float) $employee->annual_dependant_tax_credit,
                    (int) $employeeDays
                );

                // BPNG's published contribution basis is base salary. Additional
                // taxable earnings are included in PAYE but are not added to the
                // superannuation base by this payroll calculation.
                $serviceEligible = $employee->hire_date
                    && $employee->hire_date->copy()->addMonths(3)->lte($end);
                $super = $calculator->superannuation(
                    $base,
                    $companyHeadcount >= 15,
                    (bool) $serviceEligible,
                    $employerVoluntary,
                    (bool) $employee->superannuation_opt_in,
                    (bool) $employee->superannuation_exempt
                );

                $net = round($gross - $tax - $super['employee'], 2);
                $line = PayrollLine::create([
                    'payroll_run_id' => $run->id,
                    'employee_id' => $employee->id,
                    'base_pay' => $base,
                    'allowances' => $allowances,
                    'other_taxable_earnings' => $otherTaxableEarnings,
                    'gross_pay' => $gross,
                    'taxable_gross' => $gross,
                    'tax_deduction' => $tax,
                    'employee_super' => $super['employee'],
                    'employer_super' => $super['employer'],
                    'net_pay' => $net,
                    'tax_rule_version' => PngPayrollCalculator::VERSION,
                    'calculation_note' => 'PNG Income Tax Act 2025 salary and wages tax (Sections 13 and 19; Schedule 1 and Schedule 6). Base pay and the itemized taxable earnings below are aggregated for this payroll period before the PAYE calculation. Separate out-of-cycle payments across multiple payroll runs in one fortnight are not yet aggregated. These input fields do not classify exempt reimbursements, value non-cash benefits, or calculate redundancy/qualifying long-service-leave concessions. Superannuation is calculated on base pay using the current 6% employee / 8.4% employer implementation; fund remittance and external statutory review remain separate.',
                ]);

                foreach ($employeeEarnings as $earning) {
                    PayrollLineEarning::create([
                        'payroll_line_id' => $line->id,
                        'component_code' => $earning['component_code'],
                        'description' => $earning['description'],
                        'amount' => $earning['amount'],
                        'tax_treatment' => 'included_in_swt',
                        'created_by' => $request->user()->id,
                    ]);
                }
            }
        });

        return back()->with(
            'status',
            'Draft payroll run calculated. Itemized taxable allowances and additional earnings have been included in the aggregated PAYE base; review employee eligibility and supporting records before approval.'
        );
    }

    public function approve(Request $request, PayrollRun $run, PayrollLedgerPoster $ledgerPoster)
    {
        $companyId = CompanyAuthorizer::activeCompanyId($request);

        DB::transaction(function () use ($run, $request, $ledgerPoster, $companyId) {
            // Resolve inside the active company before permission checks so
            // foreign payroll IDs remain indistinguishable from missing records.
            $lockedRun = PayrollRun::where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($run->id);

            CompanyAuthorizer::requireCompanyWideAccess($request);
            CompanyAuthorizer::requirePermission($request, 'payroll.approve');
            // The middleware defers this route's generic CRUD check until after
            // the tenant-safe row lookup; enforce the Payroll runs Update grant here.
            CompanyAuthorizer::requirePermission($request, 'crud.payroll.runs.update');

            abort_unless($lockedRun->status === 'draft', 422, 'Only draft payroll runs can be approved.');
            abort_if((int) $lockedRun->created_by === (int) $request->user()->id, 403, 'The payroll creator cannot approve their own run.');
            abort_if($lockedRun->lines()->count() === 0, 422, 'Payroll run has no employee lines.');

            $lines = $lockedRun->lines()->lockForUpdate()->get();
            abort_if($lines->isEmpty(), 422, 'Payroll run has no employee lines.');
            abort_if($lines->contains(fn ($line) => (float) $line->base_pay < 0
                || (float) $line->gross_pay < 0
                || (float) $line->tax_deduction < 0
                || (float) $line->employee_super < 0
                || (float) $line->employer_super < 0
                || (float) $line->net_pay < 0), 422,
                'Payroll contains a negative pay or deduction line and cannot be approved.');

            $lockedRun->update([
                'status' => 'approved',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);
            $ledgerPoster->post($lockedRun, (int) $request->user()->id);
        });

        return back()->with(
            'status',
            'Payroll run approved and branch-attributed accrual journals posted to the general ledger. Payment execution and statutory return filing are not enabled.'
        );
    }

    public function payslip(Request $request, PayrollLine $line)
    {
        CompanyAuthorizer::requirePermission($request, 'payroll.view');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $branchId = CompanyAuthorizer::activeBranchId($request);

        $line->load(['employee', 'run', 'earnings']);
        abort_unless($line->run->company_id === $companyId, 404);
        if ($branchId !== null) {
            abort_unless((int) $line->employee->branch_id === $branchId, 404);
        }
        abort_unless($line->run->status === 'approved', 403, 'Payslips are available after payroll approval.');

        return view('payroll.payslip', ['line' => $line]);
    }
}
