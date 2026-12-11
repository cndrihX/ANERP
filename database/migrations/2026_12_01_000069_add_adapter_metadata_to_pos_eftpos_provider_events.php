<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pos_eftpos_provider_events', function (Blueprint $table) {
            $table->string('adapter_driver', 80)->nullable()->after('signature_verified');
            $table->string('adapter_version', 40)->nullable()->after('adapter_driver');
        });
    }

    public function down(): void
    {
        Schema::table('pos_eftpos_provider_events', function (Blueprint $table) {
            $table->dropColumn(['adapter_driver', 'adapter_version']);
        });
    }
};
