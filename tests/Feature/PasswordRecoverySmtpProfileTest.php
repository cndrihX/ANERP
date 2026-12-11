<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\PasswordResetController;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

final class PasswordRecoverySmtpProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_recovery_uses_the_unique_company_smtp_sender_domain_match(): void
    {
        $email = 'staff@finance.example';
        $user = $this->userWithCompanyProfiles($email, [
            [
                'host' => 'smtp.finance.example',
                'from_address' => 'erp@finance.example',
                'from_name' => 'Finance ERP',
                'username' => 'finance-user',
                'password' => 'finance-secret',
            ],
            [
                'host' => 'smtp.hr.example',
                'from_address' => 'erp@hr.example',
                'from_name' => 'HR ERP',
                'username' => 'hr-user',
                'password' => 'hr-secret',
            ],
        ]);

        $this->applyProfile($email);

        self::assertSame('smtp.finance.example', Config::get('mail.mailers.smtp.host'));
        self::assertSame('finance-user', Config::get('mail.mailers.smtp.username'));
        self::assertSame('finance-secret', Config::get('mail.mailers.smtp.password'));
        self::assertSame('erp@finance.example', Config::get('mail.from.address'));
        self::assertSame('Finance ERP', Config::get('mail.from.name'));
        self::assertNotNull($user->id);
    }

    public function test_password_recovery_refuses_to_guess_between_different_company_smtp_profiles(): void
    {
        $email = 'staff@shared.example';
        $this->userWithCompanyProfiles($email, [
            [
                'host' => 'smtp.company-a.example',
                'from_address' => 'erp@company-a.example',
                'from_name' => 'Company A',
                'username' => 'company-a',
                'password' => 'secret-a',
            ],
            [
                'host' => 'smtp.company-b.example',
                'from_address' => 'erp@company-b.example',
                'from_name' => 'Company B',
                'username' => 'company-b',
                'password' => 'secret-b',
            ],
        ]);

        try {
            $this->applyProfile($email);
            self::fail('Ambiguous company SMTP profiles must not be selected arbitrarily.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('multiple companies', $exception->getMessage());
        }
    }

    public function test_password_recovery_does_not_fall_back_to_an_appliance_wide_mailer_when_company_smtp_is_missing(): void
    {
        $user = User::create([
            'name' => 'Unconfigured SMTP User',
            'email' => 'user@no-smtp.example',
            'password' => 'test-password',
        ]);
        $company = Company::create(['name' => 'No SMTP Company', 'is_active' => true]);
        DB::table('company_user')->insert([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role_code' => 'viewer',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(RuntimeException::class);
        $this->applyProfile($user->email);
    }

    private function applyProfile(string $email): void
    {
        $controller = app(PasswordResetController::class);
        $method = new ReflectionMethod($controller, 'applyAccountMailProfile');
        $method->invoke($controller, $email);
    }

    private function userWithCompanyProfiles(string $email, array $profiles): User
    {
        $user = User::create([
            'name' => 'Multi-company User',
            'email' => $email,
            'password' => 'test-password',
        ]);

        foreach ($profiles as $index => $profile) {
            $company = Company::create([
                'name' => 'SMTP Company ' . ($index + 1),
                'is_active' => true,
            ]);

            DB::table('company_user')->insert([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'role_code' => 'viewer',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('company_system_settings')->insert([
                'company_id' => $company->id,
                'settings' => json_encode([
                    'smtp' => [
                        'host' => $profile['host'],
                        'port' => 587,
                        'encryption' => 'tls',
                        'username' => $profile['username'],
                        'password_encrypted' => Crypt::encryptString($profile['password']),
                        'from_address' => $profile['from_address'],
                        'from_name' => $profile['from_name'],
                    ],
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user;
    }
}
