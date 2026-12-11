<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('company_user_account_archives', function (Blueprint $table): void {
            $table->timestamp('restored_at')->nullable();
            $table->foreignId('restored_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('restored_user_id')->nullable();
            $table->jsonb('restore_summary')->nullable();
            $table->index(['company_id', 'restored_at'], 'company_user_archives_restore_idx');
        });
    }

    public function down(): void
    {
        Schema::table('company_user_account_archives', function (Blueprint $table): void {
            $table->dropIndex('company_user_archives_restore_idx');
            $table->dropForeign(['restored_by']);
            $table->dropColumn(['restored_at', 'restored_by', 'restored_user_id', 'restore_summary']);
        });
    }
};
