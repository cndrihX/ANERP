<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('company_notifications', function (Blueprint $table): void {
            $table->unsignedSmallInteger('email_attempt_count')->default(0);
            $table->unsignedSmallInteger('sms_attempt_count')->default(0);
            $table->timestamp('next_email_attempt_at')->nullable();
            $table->timestamp('next_sms_attempt_at')->nullable();
            $table->string('email_provider_message_id', 255)->nullable();
            $table->string('sms_provider_message_id', 255)->nullable();
            $table->timestamp('email_delivered_at')->nullable();
            $table->timestamp('sms_delivered_at')->nullable();
            $table->index(['email_status', 'next_email_attempt_at'], 'company_notifications_email_retry_idx');
            $table->index(['sms_status', 'next_sms_attempt_at'], 'company_notifications_sms_retry_idx');
            $table->index(['company_id', 'sms_provider_message_id'], 'company_notifications_sms_provider_idx');
            $table->index(['company_id', 'email_provider_message_id'], 'company_notifications_email_provider_idx');
        });
    }

    public function down(): void
    {
        Schema::table('company_notifications', function (Blueprint $table): void {
            $table->dropIndex('company_notifications_email_retry_idx');
            $table->dropIndex('company_notifications_sms_retry_idx');
            $table->dropIndex('company_notifications_sms_provider_idx');
            $table->dropIndex('company_notifications_email_provider_idx');
            $table->dropColumn([
                'email_attempt_count',
                'sms_attempt_count',
                'next_email_attempt_at',
                'next_sms_attempt_at',
                'email_provider_message_id',
                'sms_provider_message_id',
                'email_delivered_at',
                'sms_delivered_at',
            ]);
        });
    }
};
