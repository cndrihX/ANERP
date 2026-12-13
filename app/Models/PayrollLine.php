<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollLine extends Model
{
    protected $guarded = [];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(PayrollLineEarning::class, 'payroll_line_id')->orderBy('id');
    }

    public function withholdingPeriods(): HasMany
    {
        return $this->hasMany(PayrollLineWithholdingPeriod::class, 'payroll_line_id');
    }
}
