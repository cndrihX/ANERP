<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->string('run_type', 24)->default('regular')->after('pay_frequency');
            // Non-null for regular runs, null for supplementary runs. Nullable
            // unique values allow multiple supplementary payments in one period.
            $table->string('regular_period_key', 24)->nullable()->default('regular')->after('run_type');
        });

        DB::table('payroll_runs')->update(['regular_period_key' => 'regular']);

        // Replace the pre-existing all-runs uniqueness constraint with a
        // regular-run-only equivalent. Supplementary runs may share dates.
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropUnique('payroll_company_frequency_period_unique');
            $table->unique(
                ['company_id', 'pay_frequency', 'period_start', 'period_end', 'regular_period_key'],
                'payroll_company_frequency_period_slot_unique'
            );
        });

        Schema::create('payroll_line_withholding_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_line_id')->constrained('payroll_lines')->cascadeOnDelete();
            $table->date('withholding_period_start');
            $table->date('withholding_period_end');
            $table->date('coverage_start')->nullable();
            $table->date('coverage_end')->nullable();
            $table->decimal('taxable_gross', 14, 2);
            $table->decimal('tax_deduction', 14, 2);
            $table->string('tax_rule_version', 64);
            $table->timestamps();

            $table->unique(
                ['payroll_line_id', 'withholding_period_start', 'withholding_period_end'],
                'payroll_line_withholding_period_unique'
            );
            $table->index(
                ['withholding_period_start', 'withholding_period_end'],
                'payroll_withholding_period_dates_idx'
            );
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('payroll_runs', 'run_type')
            && DB::table('payroll_runs')->where('run_type', 'supplementary')->exists()) {
            throw new RuntimeException('Cannot roll back fortnight withholding while supplementary payroll runs exist. Preserve their audit trail before removing this migration.');
        }

        Schema::dropIfExists('payroll_line_withholding_periods');

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropUnique('payroll_company_frequency_period_slot_unique');
            $table->dropColumn(['run_type', 'regular_period_key']);
            $table->unique(
                ['company_id', 'pay_frequency', 'period_start', 'period_end'],
                'payroll_company_frequency_period_unique'
            );
        });
    }
};
