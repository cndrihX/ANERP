<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->string('run_type', 24)->default('regular')->after('pay_frequency');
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
        Schema::dropIfExists('payroll_line_withholding_periods');

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn('run_type');
        });
    }
};
