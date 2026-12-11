<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('company_notifications', function (Blueprint $table): void {
            $table->string('email_status', 24)->default('skipped');
            $table->string('sms_status', 24)->default('skipped');
            $table->timestamp('email_attempted_at')->nullable();
            $table->timestamp('sms_attempted_at')->nullable();
            $table->text('email_error')->nullable();
            $table->text('sms_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_notifications', function (Blueprint $table): void {
            $table->dropColumn([
                'email_status',
                'sms_status',
                'email_attempted_at',
                'sms_attempted_at',
                'email_error',
                'sms_error',
            ]);
        });
    }
};
