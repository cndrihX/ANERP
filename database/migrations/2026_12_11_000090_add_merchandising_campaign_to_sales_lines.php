<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->foreignId('merchandising_campaign_id')->nullable()->after('product_id')
                ->constrained('merchandising_campaigns')->nullOnDelete();
        });

        Schema::table('customer_invoice_lines', function (Blueprint $table) {
            $table->foreignId('merchandising_campaign_id')->nullable()->after('product_id')
                ->constrained('merchandising_campaigns')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_invoice_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merchandising_campaign_id');
        });
        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merchandising_campaign_id');
        });
    }
};
