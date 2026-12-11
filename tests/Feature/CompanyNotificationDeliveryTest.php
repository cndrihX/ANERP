<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\CompanyNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class CompanyNotificationDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_records_transport_acceptance_and_provider_delivery_receipt(): void
    {
        [$company, $user] = $this->workspace(withPhone: true);
        $this->settings($company, smsEnabled: true);
        $mailer = \Mockery::mock();
        Mail::shouldReceive('purge')->with('smtp')->once()->andReturn(null);
        Mail::shouldReceive('mailer')->with('smtp')->once()->andReturn($mailer);
        $mailer->shouldReceive('raw')->once()->andReturn(null);
        Http::fake([
            'sms.example.test/*' => Http::response(['message_id' => 'demo-001'], 202),
        ]);

        $id = app(CompanyNotificationService::class)->notifyUser(
            (int) $company->id,
            (int) $user->id,
            (string) $user->email,
            'approval_required',
            'Approval needed',
            'A request is waiting for review.'
        );

        $row = DB::table('company_notifications')->where('id', $id)->firstOrFail();
        self::assertSame('accepted', $row->email_status);
        self::assertSame('accepted', $row->sms_status);
        self::assertSame(1, (int) $row->email_attempt_count);
        self::assertSame(1, (int) $row->sms_attempt_count);
        self::assertSame('demo-001', $row->sms_provider_message_id);

        $body = json_encode([
            'channel' => 'sms',
            'message_id' => 'demo-001',
            'status' => 'delivered',
        ], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $body, 'test-delivery-secret');
        self::assertTrue(app(CompanyNotificationService::class)->applyProviderReceipt(
            (int) $company->id,
            'sms',
            $body,
            $signature
        ));

        $row = DB::table('company_notifications')->where('id', $id)->firstOrFail();
        self::assertSame('delivered', $row->sms_status);
        self::assertNotNull($row->sms_delivered_at);
        self::assertSame('accepted', $row->email_status);
        Http::assertSent(fn ($request) =>
            $request->url() === 'https://sms.example.test/messages'
            && $request['to'] === '+67570000000'
            && $request['message'] === 'A request is waiting for review.'
        );
    }

    public function test_failed_delivery_is_retried_with_backoff_and_becomes_terminal_after_five_attempts(): void
    {
        [$company, $user] = $this->workspace(withPhone: true);
        $this->settings($company, smsEnabled: true);
        $mailer = \Mockery::mock();
        Mail::shouldReceive('purge')->with('smtp')->times(5)->andReturn(null);
        Mail::shouldReceive('mailer')->with('smtp')->times(5)->andReturn($mailer);
        $mailer->shouldReceive('raw')->times(5)->andThrow(new \RuntimeException('Sensitive transport detail must not be persisted.'));
        Http::fake([
            'sms.example.test/*' => Http::response(['error' => 'unavailable'], 503),
        ]);

        $id = app(CompanyNotificationService::class)->notifyUser(
            (int) $company->id,
            (int) $user->id,
            (string) $user->email,
            'approval_required',
            'Approval needed',
            'A request is waiting for review.'
        );
        $row = DB::table('company_notifications')->where('id', $id)->firstOrFail();
        self::assertSame('failed', $row->email_status);
        self::assertSame('failed', $row->sms_status);
        self::assertSame(1, (int) $row->email_attempt_count);
        self::assertNotNull($row->next_email_attempt_at);
        self::assertSame('RuntimeException: delivery failed', $row->email_error);
        self::assertSame('SMS gateway returned HTTP 503.', $row->sms_error);

        $service = app(CompanyNotificationService::class);
        for ($attempt = 2; $attempt <= 5; $attempt++) {
            DB::table('company_notifications')->where('id', $id)->update([
                'next_email_attempt_at' => now()->subSecond(),
                'next_sms_attempt_at' => now()->subSecond(),
            ]);
            self::assertSame(2, $service->retryDueDeliveries(10));
        }

        $row = DB::table('company_notifications')->where('id', $id)->firstOrFail();
        self::assertSame('permanently_failed', $row->email_status);
        self::assertSame('permanently_failed', $row->sms_status);
        self::assertSame(5, (int) $row->email_attempt_count);
        self::assertSame(5, (int) $row->sms_attempt_count);
    }

    public function test_unconfigured_sms_is_recorded_as_skipped_not_as_a_delivery_success(): void
    {
        [$company, $user] = $this->workspace(withPhone: false);
        $this->settings($company, smsEnabled: false);
        $mailer = \Mockery::mock();
        Mail::shouldReceive('purge')->with('smtp')->once()->andReturn(null);
        Mail::shouldReceive('mailer')->with('smtp')->once()->andReturn($mailer);
        $mailer->shouldReceive('raw')->once()->andReturn(null);

        $id = app(CompanyNotificationService::class)->notifyUser(
            (int) $company->id,
            (int) $user->id,
            (string) $user->email,
            'system',
            'System message',
            'Test notification.'
        );

        $row = DB::table('company_notifications')->where('id', $id)->firstOrFail();
        self::assertSame('accepted', $row->email_status);
        self::assertSame('skipped', $row->sms_status);
        self::assertSame(0, (int) $row->sms_attempt_count);
        self::assertNull($row->next_sms_attempt_at);
    }

    private function workspace(bool $withPhone): array
    {
        $company = Company::create(['name' => 'Notification Test', 'is_active' => true]);
        $user = User::create([
            'name' => 'Notification Recipient',
            'email' => 'recipient-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);

        if ($withPhone) {
            DB::table('employees')->insert([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'employee_number' => 'NT-' . random_int(100000, 999999),
                'first_name' => 'Notification',
                'last_name' => 'Recipient',
                'email' => $user->email,
                'phone' => '+67570000000',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return [$company, $user];
    }

    private function settings(Company $company, bool $smsEnabled): void
    {
        DB::table('company_system_settings')->insert([
            'company_id' => $company->id,
            'settings' => json_encode([
                'smtp' => [
                    'host' => 'smtp.example.test',
                    'port' => 587,
                    'encryption' => 'tls',
                    'username' => 'smtp-user',
                    'password_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString('smtp-password'),
                    'from_address' => 'erp@example.test',
                    'from_name' => 'ANERP',
                ],
                'notifications' => [
                    'sms_enabled' => $smsEnabled,
                    'sms_endpoint' => 'https://sms.example.test/messages',
                    'sms_sender' => 'ANERP',
                    'delivery_webhook_secret_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString('test-delivery-secret'),
                ],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
