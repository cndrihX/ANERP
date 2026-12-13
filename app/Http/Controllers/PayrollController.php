<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollLine;
use App\Models\PayrollLineEarning;
use App\Models\PayrollRun;
use App\Services\PayrollLedgerPoster;
use App\Services\PngPayrollCalculator;
use App\Services\PngPayrollWithholdingService;
use App\Support\CompanyAuthorizer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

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

    public function store(Request $request, PngPayrollCalculator $calculator, PngPayrollWithholdingService $withholdingService)
    {
        CompanyAuthorizer::requirePermission($request, 'payroll.create');
        $companyId = CompanyAuthorizer::activeCompanyId($request);

        $rules = [
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'payment_date' => ['nullable', 'date'],
            'pay_frequency' => ['required', 'in:weekly,fortnightly,monthly'],
            'run_type' => ['sometimes', 'in:regular,supplementary'],
            'withholding_period_start' => [
                Rule::requiredIf(fn () => $request->input('run_type', 'regular') === 'supplementary'
                    || $request->input('pay_frequency') === 'weekly'),
                'nullable',
                'date',
            ],
            'taxable_earnings' => ['sometimes', 'array'],
            'taxable_earnings.*' => ['array:allowance,overtime,bonus,commission,stipend,other_taxable'],
            'taxable_earnings.*.allowance' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'taxable_earnings.*.overtime' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'taxable_earnings.*.bonus' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'taxable_earnings.*.commission' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'taxable_earnings.*.stipend' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'taxable_earnings.*.other_taxable' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
        ];

        if ($request->input('run_type', 'regular') === 'regular') {
            $rules['period_start'][] = Rule::unique('payroll_runs', 'period_start')->where(fn ($query) => $query
                ->where('company_id', $companyId)
                ->where('pay_frequency', $request->input('pay_frequency'))
                ->where('period_end', $request->input('period_end'))
                ->where('run_type', 'regular'));
        }

        $data = $request->validate($rules);
        $data['run_type'] = $data['run_type'] ?? 'regular';

        $start = Carbon::parse($data['period_start'])->startOfDay();
        $end = Carbon::parse($data['period_end'])->startOfDay();
        $days = $start->diffInDays($end) + 1;

        $runType = $data['run_type'];
        $frequency = $data['pay_frequency'];
        $taxWindowStart = null;
        $taxWindowEnd = null;

        if ($runType === 'supplementary') {
            if (!in_array($frequency, ['weekly', 'fortnightly'], true)) {
                throw ValidationException::withMessages([
                    'pay_frequency' => 'Supplementary runs are currently supported for weekly and fortnightly employees. Monthly-period allocation requires a separate reviewed workflow.',
                ]);
            }
            $taxWindowStart = Carbon::parse($data['withholding_period_start'])->startOfDay();
            $taxWindowEnd = $taxWindowStart->copy()->addDays(13);
            if ($days > 14 || $start->lt($taxWindowStart) || $end->gt($taxWindowEnd)) {
                throw ValidationException::withMessages([
                    'period_start' => 'A supplementary payment period must fit inside its selected 14-day withholding period.',
                ]);
            }
        } elseif ($frequency === 'weekly') {
            if ($days !== 7) {
                throw ValidationException::withMessages([
                    'period_end' => 'A regular weekly payroll period must contain exactly 7 days.',
                ]);
            }
            $taxWindowStart = Carbon::parse($data['withholding_period_start'])->startOfDay();
            $taxWindowEnd = $taxWindowStart->copy()->addDays(13);
            if ($start->lt($taxWindowStart) || $end->gt($taxWindowEnd)) {
                throw ValidationException::withMessages([
                    'withholding_period_start' => 'The weekly payroll period must fit inside the selected 14-day withholding period.',
                ]);
            }
        } elseif ($frequency === 'fortnightly') {
            if ($days !== 14) {
                throw ValidationException::withMessages([
                    'period_end' => 'A regular fortnightly payroll period must contain exactly 14 days.',
                ]);
            }
            $taxWindowStart = $start->copy();
            $taxWindowEnd = $end->copy();
        } elseif ($days < 28 || $days > 31) {
            throw ValidationException::withMessages([
                'period_end' => 'A regular monthly payroll period must contain 28 to 31 days.',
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

        if ($runType === 'supplementary' && $normalizedEarnings === []) {
            throw ValidationException::withMessages([
                'taxable_earnings' => 'Enter at least one taxable payment component for a supplementary run. No base salary is generated in this run type.',
            ]);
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
            $employerVoluntary,
            $withholdingService,
            $taxWindowStart,
            $taxWindowEnd,
            $runType
        ) {
            $run = PayrollRun::create([
                'company_id' => $companyId,
                'run_number' => 'PAY-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(6)),
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
                'payment_date' => $data['payment_date'] ?? null,
                'created_by' => $request->user()->id,
                'currency' => 'PGK',
                'pay_frequency' => $data['pay_frequency'],
                'run_type' => $runType,
                'regular_period_key' => $runType === 'regular' ? 'regular' : null,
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

                $employeeEarnings = $normalizedEarnings[$employee->id] ?? [];
                if ($runType === 'supplementary' && $employeeEarnings === []) {
                    continue;
                }
                $base = $runType === 'supplementary'
                    ? 0.0
                    : round((float) $employee->base_salary * $employeeDays / $days, 2);
                $allowances = round((float) collect($employeeEarnings)
                    ->where('component_code', 'allowance')
                    ->sum('amount'), 2);
                $otherTaxableEarnings = round((float) collect($employeeEarnings)
                    ->where('component_code', '!=', 'allowance')
                    ->sum('amount'), 2);

                // Combine the taxable components of this run first. For weekly,
                // fortnightly and supplementary runs, the withholding service then
                // offsets prior approved payments in the same statutory fortnight.
                $gross = round($base + $allowances + $otherTaxableEarnings, 2);
                $withholdingResult = null;
                if ($taxWindowStart && $taxWindowEnd) {
                    $withholdingResult = $withholdingService->calculateIncremental(
                        $employee,
                        (int) $companyId,
                        $taxWindowStart->toDateString(),
                        $taxWindowEnd->toDateString(),
                        $employeeStart->toDateString(),
                        $employeeEnd->toDateString(),
                        $gross,
                        $calculator
                    );
                    $tax = $withholdingResult['tax_deduction'];
                } else {
                    // Monthly regular runs continue to use Schedule 6 clause 5
                    // period segmentation in the calculator. Their individual
                    // fortnight slices are not yet linked to supplementary runs.
                    $tax = $calculator->salaryAndWagesTax(
                        $gross,
                        $employee->tax_residency,
                        (bool) $employee->employment_declaration_received,
                        (float) $employee->annual_dependant_tax_credit,
                        (int) $employeeDays
                    );
                }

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
                    'calculation_note' => $taxWindowStart
                        ? 'PNG Income Tax Act 2025 Schedule 6 withholding period. This line is aggregated with other approved payments for the selected 14-day period (or part period); a later payment creates an incremental PAYE adjustment, including a negative correction where required. Supplementary runs do not generate base salary. Monthly runs are not yet cross-linked to separate supplementary payments. External statutory review and official case fixtures remain required.'
                        : 'PNG Income Tax Act 2025 salary and wages tax (Sections 13 and 19; Schedule 1 and Schedule 6). Base pay and itemized taxable earnings are aggregated for this monthly payroll period. Separate supplementary payments are not yet linked to the monthly run\'s clause 5 fortnight allocations. Exempt reimbursements, non-cash benefit valuation, salary packaging and termination concessions require separate reviewed handling. Superannuation uses the existing base-pay calculation; fund remittance and external statutory review remain separate.',
                ]);

                if ($withholdingResult && $taxWindowStart && $taxWindowEnd) {
                    $line->withholdingPeriods()->create([
                        'withholding_period_start' => $taxWindowStart->toDateString(),
                        'withholding_period_end' => $taxWindowEnd->toDateString(),
                        'coverage_start' => $employeeStart->toDateString(),
                        'coverage_end' => $employeeEnd->toDateString(),
                        'taxable_gross' => $gross,
                        'tax_deduction' => $tax,
                        'tax_rule_version' => PngPayrollCalculator::VERSION,
                    ]);
                }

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
            'Draft payroll run calculated. Itemized taxable earnings and approved prior payments in the selected fortnight have been included in the PAYE calculation where cross-run aggregation is supported. Review employee eligibility and supporting records before approval.'
        );
    }

    public function approve(Request $request, PayrollRun $run, PayrollLedgerPoster $ledgerPoster)
    {
        $calculator = app(PngPayrollCalculator::class);
        $withholdingService = app(PngPayrollWithholdingService::class);
        $companyId = CompanyAuthorizer::activeCompanyId($request);

        DB::transaction(function () use ($run, $request, $ledgerPoster, $companyId, $calculator, $withholdingService) {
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

            $lines = $lockedRun->lines()->with(['employee', 'withholdingPeriods'])->lockForUpdate()->get();
            abort_if($lines->isEmpty(), 422, 'Payroll run has no employee lines.');

            foreach ($lines as $line) {
                $withholdingService->recalculateLine($line, (int) $lockedRun->company_id, $calculator);
                $line->refresh();
            }

            abort_if($lines->contains(fn ($line) => (float) $line->base_pay < 0
                || (float) $line->gross_pay < 0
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

        $line->load(['employee', 'run', 'earnings', 'withholdingPeriods']);
        abort_unless($line->run->company_id === $companyId, 404);
        if ($branchId !== null) {
            abort_unless((int) $line->employee->branch_id === $branchId, 404);
        }
        abort_unless($line->run->status === 'approved', 403, 'Payslips are available after payroll approval.');

        return view('payroll.payslip', ['line' => $line]);
    }
}
