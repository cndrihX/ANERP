<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('portal_owner_subject', 191)->nullable()->index();
            $table->string('portal_owner_company_ref', 191)->nullable()->index();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('password_expires_at')->nullable()->index();
        });
        Schema::create('sandbox_preview_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable()->index();
            $table->timestamps();
            $table->index(['company_id', 'user_id', 'revoked_at'], 'sandbox_preview_owner_idx');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sandbox_preview_sessions ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE sandbox_preview_sessions FORCE ROW LEVEL SECURITY');
            DB::statement("CREATE POLICY anerpsandbox_preview_scope ON sandbox_preview_sessions USING (company_id = NULLIF(current_setting('anerp.company_id', true), '')::bigint) WITH CHECK (company_id = NULLIF(current_setting('anerp.company_id', true), '')::bigint)");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS anerpsandbox_preview_scope ON sandbox_preview_sessions');
        }
        Schema::dropIfExists('sandbox_preview_sessions');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['must_change_password', 'password_expires_at']);
        });
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['portal_owner_subject', 'portal_owner_company_ref']);
        });
    }
};
