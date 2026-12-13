<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PayrollLine;
use App\Models\PayrollLineWithholdingPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PngPayrollWithholdingService
{
    /**
     * Calculate the withholding adjustment for one separate payment in a
     * statutory fortnight. Only already-approved payroll lines are prior
     * payments; draft runs are recalculated when they are approved.
     *
     * Coverage intervals are unioned so two weekly runs or an additional
     * payment do not count the same service days twice.
     */
    public function calculateIncremental(
        Employee $employee,
        int $companyId,
        string $withholdingPeriodStart,
        string $withholdingPeriodEnd,
        string $coverageStart,
        string $coverageEnd,
        float $currentTaxableGross,
        PngPayrollCalculator $calculator
    ): array {
        $periodStart = Carbon::parse($withholdingPeriodStart)->startOfDay();
        $periodEnd = Carbon::parse($withholdingPeriodEnd)->startOfDay();
        $coverageFrom = Carbon::parse($coverageStart)->startOfDay();
        $coverageTo = Carbon::parse($coverageEnd)->startOfDay();
        $periodDays = $periodStart->diffInDays($periodEnd) + 1;

        if ($periodEnd->lt($periodStart) || $periodDays < 1 || $periodDays > 14 || $coverageFrom->gt($coverageTo)
            || $coverageFrom->lt($periodStart) || $coverageTo->gt($periodEnd)
            || $currentTaxableGross < 0) {
            throw ValidationException::withMessages([
                'withholding_period_start' => 'The withholding period must be 1–14 consecutive days and contain the payment coverage dates.',
            ]);
        }

        // Serialize calculations for this employee so concurrent payroll
        // approvals cannot both calculate from the same prior withheld total.
        $lockedEmployee = Employee::query()
            ->where('company_id', $companyId)
            ->lockForUpdate()
            ->findOrFail($employee->id);

        $priorRows = DB::table('payroll_line_withholding_periods as withholding_periods')
            ->join('payroll_lines', 'payroll_lines.id', '=', 'withholding_periods.payroll_line_id')
            ->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_lines.payroll_run_id')
            ->where('payroll_runs.company_id', $companyId)
            ->where('payroll_runs.status', 'approved')
            ->where('payroll_lines.employee_id', $lockedEmployee->id)
            ->whereDate('withholding_periods.withholding_period_start', $periodStart->toDateString())
            ->whereDate('withholding_periods.withholding_period_end', $periodEnd->toDateString())
            ->get([
                'withholding_periods.taxable_gross',
                'withholding_periods.tax_deduction',
                'withholding_periods.coverage_start',
                'withholding_periods.coverage_end',
            ]);

        $priorGross = round((float) $priorRows->sum('taxable_gross'), 2);
        $priorWithheld = round((float) $priorRows->sum('tax_deduction'), 2);
        $totalGross = round($priorGross + $currentTaxableGross, 2);

        $coverageIntervals = $priorRows
            ->filter(fn ($row) => $row->coverage_start && $row->coverage_end)
            ->map(fn ($row) => [
                Carbon::parse($row->coverage_start)->startOfDay(),
                Carbon::parse($row->coverage_end)->startOfDay(),
            ])
            ->values()
            ->all();
        $coverageIntervals[] = [$coverageFrom, $coverageTo];
        $coveredDays = min($periodDays, $this->countUnionDays($coverageIntervals));

        $targetTax = $calculator->salaryAndWagesTax(
            $totalGross,
            $lockedEmployee->tax_residency,
            (bool) $lockedEmployee->employment_declaration_received,
            (float) $lockedEmployee->annual_dependant_tax_credit,
            max(1, $coveredDays)
        );

        // A negative adjustment is intentional: when a later payment changes
        // the covered days or aggregate fortnight amount, it refunds prior
        // excess withholding through this run instead of silently overtaxing.
        $incrementalTax = round($targetTax - $priorWithheld, 2);

        return [
            'taxable_gross' => $totalGross,
            'period_days' => max(1, $coveredDays),
            'prior_taxable_gross' => $priorGross,
            'prior_tax_withheld' => $priorWithheld,
            'aggregate_tax_liability' => $targetTax,
            'tax_deduction' => $incrementalTax,
        ];
    }

    public function recalculateLine(
        PayrollLine $line,
        int $companyId,
        PngPayrollCalculator $calculator
    ): void {
        $line->loadMissing(['employee', 'withholdingPeriods']);
        $period = $line->withholdingPeriods->first();

        if (!$period) {
            return;
        }

        $result = $this->calculateIncremental(
            $line->employee,
            $companyId,
            $period->withholding_period_start->toDateString(),
            $period->withholding_period_end->toDateString(),
            $period->coverage_start->toDateString(),
            $period->coverage_end->toDateString(),
            (float) $period->taxable_gross,
            $calculator
        );

        $period->update(['tax_deduction' => $result['tax_deduction']]);
        $line->update([
            'tax_deduction' => $result['tax_deduction'],
            'net_pay' => round(
                (float) $line->gross_pay
                - $result['tax_deduction']
                - (float) $line->employee_super,
                2
            ),
        ]);
    }

    private function countUnionDays(array $intervals): int
    {
        usort($intervals, fn ($a, $b) => $a[0]->getTimestamp() <=> $b[0]->getTimestamp());

        $totalDays = 0;
        $currentStart = null;
        $currentEnd = null;

        foreach ($intervals as [$start, $end]) {
            if ($currentStart === null) {
                $currentStart = $start->copy();
                $currentEnd = $end->copy();
                continue;
            }

            if ($start->gt($currentEnd->copy()->addDay())) {
                $totalDays += $currentStart->diffInDays($currentEnd) + 1;
                $currentStart = $start->copy();
                $currentEnd = $end->copy();
                continue;
            }

            if ($end->gt($currentEnd)) {
                $currentEnd = $end->copy();
            }
        }

        if ($currentStart !== null && $currentEnd !== null) {
            $totalDays += $currentStart->diffInDays($currentEnd) + 1;
        }

        return $totalDays;
    }
}
