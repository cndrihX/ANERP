<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('audit_events', function (Blueprint $table) {
            $table->string('module_key', 40)->nullable()->index();
            $table->string('submodule_key', 60)->nullable();
            $table->string('action_key', 30)->nullable();
            $table->string('outcome', 30)->nullable();
            $table->string('http_method', 10)->nullable();
            $table->string('route_name', 160)->nullable();
            $table->string('actor_role_code', 80)->nullable();
            $table->unsignedBigInteger('actor_branch_id')->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->index(['company_id', 'module_key', 'created_at'], 'audit_company_module_created_idx');
            $table->index(['company_id', 'user_id', 'created_at'], 'audit_company_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('audit_events', function (Blueprint $table) {
            $table->dropIndex('audit_company_module_created_idx');
            $table->dropIndex('audit_company_user_created_idx');
            $table->dropColumn([
                'module_key', 'submodule_key', 'action_key', 'outcome', 'http_method',
                'route_name', 'actor_role_code', 'actor_branch_id', 'user_agent',
            ]);
        });
    }
};
