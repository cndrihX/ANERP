<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('merchandising_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('campaign_code', 60);
            $table->string('name', 180);
            $table->string('campaign_type', 40);
            $table->string('objective', 500)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('budget', 14, 2)->default(0);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->string('status', 24)->default('draft');
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedInteger('approval_stage_index')->default(0);
            $table->json('approval_stage_role_codes')->nullable();
            $table->text('approval_note')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'campaign_code']);
            $table->index(['company_id', 'status', 'starts_on', 'ends_on']);
        });

        Schema::create('merchandising_campaign_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained('merchandising_campaigns')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('placement', 80)->nullable();
            $table->decimal('target_quantity', 14, 3)->default(0);
            $table->decimal('promotional_price', 14, 2)->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
            $table->unique(['campaign_id', 'product_id']);
            $table->index(['company_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchandising_campaign_items');
        Schema::dropIfExists('merchandising_campaigns');
    }
};
