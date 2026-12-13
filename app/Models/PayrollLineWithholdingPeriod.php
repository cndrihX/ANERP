<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollLineWithholdingPeriod extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'withholding_period_start' => 'date',
            'withholding_period_end' => 'date',
            'coverage_start' => 'date',
            'coverage_end' => 'date',
            'taxable_gross' => 'decimal:2',
            'tax_deduction' => 'decimal:2',
        ];
    }

    public function payrollLine(): BelongsTo
    {
        return $this->belongsTo(PayrollLine::class, 'payroll_line_id');
    }
}
