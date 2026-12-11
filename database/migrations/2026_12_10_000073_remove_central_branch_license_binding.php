<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('branches', 'central_branch_id')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->dropUnique('branches_central_branch_id_unique');
                $table->dropColumn('central_branch_id');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('branches', 'central_branch_id')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->uuid('central_branch_id')->nullable()->unique();
            });
        }
    }
};
