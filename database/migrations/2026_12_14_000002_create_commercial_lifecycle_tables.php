<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (!Schema::hasColumn('companies', 'is_sandbox')) $table->boolean('is_sandbox')->default(false);
            if (!Schema::hasColumn('companies', 'preview_domain')) $table->string('preview_domain', 253)->nullable()->unique();
            if (!Schema::hasColumn('companies', 'sandbox_expires_at')) $table->timestamp('sandbox_expires_at')->nullable()->index();
            if (!Schema::hasColumn('companies', 'sandbox_status')) $table->string('sandbox_status', 24)->nullable()->index();
            if (!Schema::hasColumn('companies', 'promoted_at')) $table->timestamp('promoted_at')->nullable();
            if (!Schema::hasColumn('companies', 'source_sandbox_id')) $table->unsignedBigInteger('source_sandbox_id')->nullable()->index();
        });

        Schema::create('org_architecture_proposals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('blueprint_id')->nullable()->constrained('industry_blueprints')->nullOnDelete();
            $table->unsignedInteger('blueprint_version')->nullable();
            $table->string('proposal_number', 60)->unique();
            $table->unsignedInteger('revision')->default(1);
            $table->string('status', 24)->default('draft')->index();
            $table->jsonb('graph_snapshot');
            $table->jsonb('validation_snapshot')->nullable();
            $table->jsonb('compiler_manifest')->nullable();
            $table->jsonb('compliance_snapshot')->nullable();
            $table->unsignedInteger('seat_count')->default(0);
            $table->unsignedInteger('branch_count')->default(0);
            $table->unsignedInteger('warehouse_count')->default(0);
            $table->jsonb('enabled_modules')->default('[]');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_notes')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status', 'created_at'], 'org_architecture_proposals_company_status_idx');
            $table->unique(['company_id', 'revision'], 'org_architecture_proposals_company_revision_uq');
        });

        Schema::create('company_licenses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('proposal_id');
            $table->string('license_number', 80)->unique();
            $table->string('tier', 32);
            $table->string('status', 24)->default('pending_payment')->index();
            $table->unsignedInteger('max_users');
            $table->unsignedInteger('max_branches');
            $table->unsignedInteger('max_warehouses');
            $table->jsonb('enabled_modules')->default('[]');
            $table->string('signature_algorithm', 24)->nullable();
            $table->string('key_id', 80)->nullable();
            $table->text('signature')->nullable();
            $table->char('license_hash', 64)->nullable();
            $table->jsonb('license_payload')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->foreign('proposal_id')->references('id')->on('org_architecture_proposals')->restrictOnDelete();
            $table->index(['company_id', 'status', 'expires_at'], 'company_licenses_entitlement_idx');
        });

        Schema::create('license_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('proposal_id');
            $table->uuid('license_id')->nullable();
            $table->string('invoice_number', 80)->unique();
            $table->string('payment_reference', 80)->unique();
            $table->char('currency', 3)->default('PGK');
            $table->decimal('subtotal', 18, 2);
            $table->decimal('gst_rate', 7, 4)->default(0);
            $table->decimal('gst_amount', 18, 2)->default(0);
            $table->decimal('total_amount', 18, 2);
            $table->jsonb('tax_snapshot')->nullable();
            $table->string('status', 24)->default('issued')->index();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->foreign('proposal_id')->references('id')->on('org_architecture_proposals')->restrictOnDelete();
            $table->foreign('license_id')->references('id')->on('company_licenses')->nullOnDelete();
            $table->index(['company_id', 'status', 'created_at'], 'license_invoices_company_status_idx');
        });

        Schema::create('license_invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('invoice_id');
            $table->string('item_code', 80);
            $table->string('description', 255);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('line_subtotal', 18, 2);
            $table->jsonb('metadata')->nullable();
            $table->timestamps();
            $table->foreign('invoice_id')->references('id')->on('license_invoices')->cascadeOnDelete();
            $table->index('invoice_id');
        });

        Schema::create('license_payment_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('invoice_id');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('storage_disk', 32)->default('private');
            $table->string('storage_path', 500);
            $table->string('original_filename', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('file_size');
            $table->char('checksum_sha256', 64);
            $table->string('bank_name', 80)->nullable();
            $table->string('payment_reference', 80);
            $table->date('remittance_date')->nullable();
            $table->string('verification_status', 24)->default('pending')->index();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->foreign('invoice_id')->references('id')->on('license_invoices')->cascadeOnDelete();
            $table->index(['company_id', 'verification_status', 'created_at'], 'license_receipts_review_idx');
        });

        Schema::create('license_payment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('invoice_id');
            $table->string('provider', 24);
            $table->string('provider_event_id', 180);
            $table->string('event_type', 100);
            $table->jsonb('payload_snapshot')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->foreign('invoice_id')->references('id')->on('license_invoices')->cascadeOnDelete();
            $table->unique(['provider', 'provider_event_id'], 'license_payment_events_provider_event_uq');
            $table->index(['company_id', 'invoice_id', 'processed_at']);
        });

        $this->enableTenantRls();
    }

    private function enableTenantRls(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') return;

        foreach (['org_architecture_proposals', 'company_licenses', 'license_invoices', 'license_payment_receipts', 'license_payment_events'] as $table) {
            $policy = 'anerp_scope_' . substr(hash('sha256', $table), 0, 12);
            DB::statement('ALTER TABLE "' . $table . '" ENABLE ROW LEVEL SECURITY');
            DB::statement("CREATE POLICY \"{$policy}\" ON \"{$table}\" USING (company_id = NULLIF(current_setting('anerp.company_id', true), '')::bigint) WITH CHECK (company_id = NULLIF(current_setting('anerp.company_id', true), '')::bigint)");
        }

        DB::statement('ALTER TABLE license_invoice_items ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY anerp_scope_license_invoice_items ON license_invoice_items USING (EXISTS (SELECT 1 FROM license_invoices i WHERE i.id = invoice_id AND i.company_id = NULLIF(current_setting('anerp.company_id', true), '')::bigint)) WITH CHECK (EXISTS (SELECT 1 FROM license_invoices i WHERE i.id = invoice_id AND i.company_id = NULLIF(current_setting('anerp.company_id', true), '')::bigint))");
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            foreach (['org_architecture_proposals', 'company_licenses', 'license_invoices', 'license_payment_receipts', 'license_payment_events'] as $table) {
                $policy = 'anerp_scope_' . substr(hash('sha256', $table), 0, 12);
                DB::statement('DROP POLICY IF EXISTS "' . $policy . '" ON "' . $table . '"');
            }
            DB::statement('DROP POLICY IF EXISTS anerp_scope_license_invoice_items ON license_invoice_items');
        }

        Schema::dropIfExists('license_payment_events');
        Schema::dropIfExists('license_payment_receipts');
        Schema::dropIfExists('license_invoice_items');
        Schema::dropIfExists('license_invoices');
        Schema::dropIfExists('company_licenses');
        Schema::dropIfExists('org_architecture_proposals');

        Schema::table('companies', function (Blueprint $table): void {
            foreach (['preview_domain', 'sandbox_expires_at', 'sandbox_status', 'promoted_at', 'source_sandbox_id', 'is_sandbox'] as $column) {
                if (Schema::hasColumn('companies', $column)) $table->dropColumn($column);
            }
        });
    }
};
