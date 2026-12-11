<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->uuid('central_company_id')->nullable()->unique();
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->uuid('central_branch_id')->nullable()->unique();
        });

        Schema::create('company_user_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('permission_code', 100);
            $table->enum('effect', ['allow', 'deny']);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'user_id', 'permission_code'], 'company_user_permission_unique');
            $table->index(['company_id', 'user_id'], 'company_user_permission_member_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_user_permissions');
        Schema::table('branches', function (Blueprint $table) {
            $table->dropUnique('branches_central_branch_id_unique');
            $table->dropColumn('central_branch_id');
        });
        Schema::table('companies', function (Blueprint $table) {
            $table->dropUnique('companies_central_company_id_unique');
            $table->dropColumn('central_company_id');
        });
    }
};
