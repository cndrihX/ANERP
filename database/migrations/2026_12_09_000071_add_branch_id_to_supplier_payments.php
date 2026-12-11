<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('supplier_payments', 'branch_id')) {
            Schema::table('supplier_payments', function (Blueprint $table) {
                $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
                $table->index(['company_id', 'branch_id'], 'supplier_payment_company_branch_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('supplier_payments', 'branch_id')) {
            Schema::table('supplier_payments', function (Blueprint $table) {
                $table->dropIndex('supplier_payment_company_branch_idx');
                $table->dropConstrainedForeignId('branch_id');
            });
        }
    }
};
