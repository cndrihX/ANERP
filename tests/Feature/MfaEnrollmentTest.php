<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

final class MfaEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_privileged_member_must_enroll_totp_and_recovery_codes_are_single_use(): void
    {
        $company = Company::create(['name' => 'MFA Company', 'is_active' => true]);
        $user = User::create([
            'name' => 'MFA Owner',
            'email' => 'mfa-owner@example.test',
            'password' => 'a-long-test-password',
        ]);
        $user->companies()->attach($company->id, ['role_code' => 'owner', 'is_active' => true]);

        $this->actingAs($user)->withSession(['active_company_id' => $company->id])
            ->get(route('dashboard'))
            ->assertRedirect(route('mfa.settings'));

        $this->get(route('mfa.settings'))->assertOk();
        $this->post(route('mfa.setup'))->assertRedirect(route('mfa.settings'))
            ->assertSessionHas('mfa_setup_secret');

        $secret = $this->app['session.store']->get('mfa_setup_secret');
        self::assertNotEmpty($secret);
        $totp = new TotpService();
        $code = $totp->codeAt($secret, now()->timestamp);

        $this->post(route('mfa.confirm'), ['code' => $code])
            ->assertRedirect(route('mfa.settings'))
            ->assertSessionHas('mfa_verified_user_id', $user->id)
            ->assertSessionHas('active_company_id', $company->id);

        $user->refresh();
        self::assertNotNull($user->mfa_enabled_at);
        self::assertNotSame($secret, $user->mfa_secret);
        self::assertSame($secret, Crypt::decryptString($user->mfa_secret));
        self::assertCount(10, $user->mfa_recovery_codes);

        $recoveryCodes = $this->app['session.store']->get('mfa_recovery_codes_once');
        self::assertCount(10, $recoveryCodes);
        self::assertNotSame($recoveryCodes[0], $user->mfa_recovery_codes[0]);

        $this->app['session.store']->forget('mfa_verified_user_id');
        $this->post(route('mfa.challenge.verify'), ['recovery_code' => $recoveryCodes[0]])
            ->assertRedirect()
            ->assertSessionHas('mfa_verified_user_id', $user->id)
            ->assertSessionHas('active_company_id', $company->id);

        $user->refresh();
        self::assertCount(9, $user->mfa_recovery_codes);

        $this->app['session.store']->forget('mfa_verified_user_id');
        $this->post(route('mfa.challenge.verify'), ['recovery_code' => $recoveryCodes[0]])
            ->assertSessionHasErrors('code');
        $user->refresh();
        self::assertCount(9, $user->mfa_recovery_codes);
    }
}
