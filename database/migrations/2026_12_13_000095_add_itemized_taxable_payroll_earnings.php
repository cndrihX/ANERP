<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->decimal('other_taxable_earnings', 14, 2)->default(0)->after('allowances');
        });

        Schema::create('payroll_line_taxable_earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_line_id')->constrained('payroll_lines')->cascadeOnDelete();
            $table->string('component_code', 32);
            $table->string('description', 120);
            $table->decimal('amount', 14, 2);
            $table->string('tax_treatment', 32)->default('included_in_swt');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['payroll_line_id', 'component_code'], 'payroll_line_earning_component_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_line_taxable_earnings');

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->dropColumn('other_taxable_earnings');
        });
    }
};
