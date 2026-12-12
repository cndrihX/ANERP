<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('scanner_device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->char('token_hash', 64)->unique();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'warehouse_id', 'revoked_at']);
        });

        Schema::create('scanner_scan_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_count_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_count_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('device_token_id')->constrained('scanner_device_tokens')->cascadeOnDelete();
            $table->foreignId('scanned_by')->constrained('users')->restrictOnDelete();
            $table->string('barcode', 120);
            $table->decimal('quantity', 14, 3);
            $table->string('idempotency_key', 120);
            $table->timestamp('scanned_at');
            $table->timestamps();
            $table->unique(['company_id', 'idempotency_key'], 'scanner_scan_events_idempotency_unique');
            $table->index(['company_id', 'stock_count_id', 'scanned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scanner_scan_events');
        Schema::dropIfExists('scanner_device_tokens');
    }
};
