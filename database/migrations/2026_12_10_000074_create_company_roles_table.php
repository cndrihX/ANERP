<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('company_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('role_code', 80);
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->jsonb('permissions');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'role_code'], 'company_roles_company_code_unique');
            $table->index(['company_id', 'is_active'], 'company_roles_company_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_roles');
    }
};
