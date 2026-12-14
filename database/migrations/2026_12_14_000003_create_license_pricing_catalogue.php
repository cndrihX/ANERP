<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('license_pricing_catalogue', function (Blueprint $table): void {
            $table->id();
            $table->string('item_code', 100)->unique();
            $table->string('item_type', 24); // tier, seat, branch, warehouse, module_pack
            $table->string('tier_code', 32)->nullable();
            $table->string('billing_interval', 16)->default('annual'); // monthly or annual
            $table->char('currency', 3)->default('PGK');
            $table->decimal('unit_price', 18, 2);
            $table->boolean('gst_applicable')->default(false);
            $table->decimal('gst_rate', 7, 4)->default(0);
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->jsonb('metadata')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['item_type', 'tier_code', 'billing_interval', 'is_active'], 'license_pricing_active_idx');
            $table->index(['effective_from', 'effective_until'], 'license_pricing_effective_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_pricing_catalogue');
    }
};
