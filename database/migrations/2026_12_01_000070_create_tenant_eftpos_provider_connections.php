<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pos_eftpos_provider_events', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        DB::table('pos_eftpos_provider_events')->whereNull('company_id')
            ->orderBy('id')->chunkById(500, function ($events) {
                foreach ($events as $event) {
                    if (!$event->pos_transaction_id) {
                        continue;
                    }

                    $companyId = DB::table('pos_transactions')
                        ->where('id', $event->pos_transaction_id)->value('company_id');

                    if ($companyId) {
                        DB::table('pos_eftpos_provider_events')
                            ->where('id', $event->id)->update(['company_id' => $companyId]);
                    }
                }
            });

        Schema::table('pos_eftpos_provider_events', function (Blueprint $table) {
            $table->dropUnique('pos_eftpos_provider_event_unique');
            $table->unique(['company_id', 'provider', 'event_id'], 'pos_eftpos_company_provider_event_unique');
            $table->index(['company_id', 'received_at'], 'pos_eftpos_company_received_idx');
        });

        Schema::create('pos_eftpos_provider_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('provider_code', 80);
            $table->string('display_name', 120);
            $table->string('driver', 80)->default('hmac_json');
            $table->json('configuration');
            $table->text('secret_ciphertext');
            $table->char('endpoint_key_hash', 64)->unique();
            $table->boolean('is_active')->default(true);
            $table->string('certification_status', 24)->default('not_run');
            $table->timestamp('certified_at')->nullable();
            $table->json('certification_results')->nullable();
            $table->timestamp('last_received_at')->nullable();
            $table->string('last_event_id', 160)->nullable();
            $table->string('last_processing_status', 32)->nullable();
            $table->text('last_message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'provider_code'], 'pos_eftpos_company_provider_code_idx');
            $table->index(['company_id', 'is_active'], 'pos_eftpos_connections_active_idx');
            $table->index(['company_id', 'branch_id'], 'pos_eftpos_connections_branch_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_eftpos_provider_connections');

        Schema::table('pos_eftpos_provider_events', function (Blueprint $table) {
            $table->dropUnique('pos_eftpos_company_provider_event_unique');
            $table->dropIndex('pos_eftpos_company_received_idx');
            $table->dropConstrainedForeignId('company_id');
            $table->unique(['provider', 'event_id'], 'pos_eftpos_provider_event_unique');
        });
    }
};
