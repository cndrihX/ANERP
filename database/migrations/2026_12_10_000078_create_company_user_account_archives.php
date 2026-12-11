<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('company_invitations', function (Blueprint $table): void {
            $table->dropForeign(['invited_by']);
            $table->unsignedBigInteger('invited_by')->nullable()->change();
            $table->foreign('invited_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('company_user_account_archives', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('target_user_id');
            $table->string('target_name', 255);
            $table->string('target_email', 255);
            $table->string('archive_filename', 255);
            $table->string('destination', 24);
            $table->char('sha256', 64);
            $table->jsonb('record_counts');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'target_user_id', 'created_at'], 'company_user_archives_target_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_user_account_archives');
        // Keep invited_by nullable after downgrade: deleted accounts cannot be
        // reconstructed from an archive and would otherwise block rollback.
    }
};
