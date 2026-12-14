<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\PortalSandboxProvisioningService;
use App\Services\SandboxProvisioningService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class PortalSandboxProvisioningSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['anerp.portal_provisioning_secret' => str_repeat('p', 48)]);
    }

    public function test_signed_provisioning_rejects_a_stale_timestamp_before_provisioning(): void
    {
        $payload = [
            'portal_subject' => 'portal-user-001',
            'portal_company_ref' => 'portal-company-001',
            'name' => 'Replay Guard Preview',
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->subMinutes(6)->timestamp;
        $requestId = (string) Str::uuid();
        $signature = hash_hmac(
            'sha256',
            $timestamp . "\n" . $requestId . "\n" . hash('sha256', $body),
            (string) config('anerp.portal_provisioning_secret')
        );

        $this->expectException(HttpException::class);
        app(PortalSandboxProvisioningService::class)->provision(
            $payload,
            $body,
            $timestamp,
            $requestId,
            $signature
        );
    }

    public function test_signed_provisioning_rejects_an_invalid_signature(): void
    {
        $payload = [
            'portal_subject' => 'portal-user-002',
            'portal_company_ref' => 'portal-company-002',
            'name' => 'Signature Guard Preview',
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        $this->expectException(HttpException::class);
        app(PortalSandboxProvisioningService::class)->provision(
            $payload,
            $body,
            (string) now()->timestamp,
            (string) Str::uuid(),
            str_repeat('0', 64)
        );
    }

    public function test_a_successful_request_id_cannot_be_replayed(): void
    {
        $payload = [
            'portal_subject' => 'portal-user-003',
            'portal_company_ref' => 'portal-company-003',
            'name' => 'Signed Preview',
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;
        $requestId = (string) Str::uuid();
        $signature = hash_hmac(
            'sha256',
            $timestamp . "\n" . $requestId . "\n" . hash('sha256', $body),
            (string) config('anerp.portal_provisioning_secret')
        );

        $service = app(PortalSandboxProvisioningService::class);
        $result = $service->provision($payload, $body, $timestamp, $requestId, $signature);

        self::assertArrayHasKey('company_id', $result);
        self::assertSame(1, (int) $result['published_version']);
        self::assertSame('signed-preview.test', $result['preview_domain']);
        self::assertNotEmpty($result['initial_credentials']);

        $this->assertDatabaseHas('companies', [
            'id' => $result['company_id'],
            'portal_owner_subject' => 'portal-user-003',
            'portal_owner_company_ref' => 'portal-company-003',
            'preview_domain' => 'signed-preview.test',
            'is_sandbox' => true,
        ]);
        $this->assertDatabaseHas('portal_provisioning_requests', [
            'request_id' => $requestId,
            'portal_company_ref' => 'portal-company-003',
            'company_id' => $result['company_id'],
            'payload_sha256' => hash('sha256', $body),
        ]);

        try {
            $service->provision($payload, $body, $timestamp, $requestId, $signature);
            self::fail('A previously accepted request ID must be rejected.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }

        $this->assertDatabaseCount('portal_provisioning_requests', 1);
        $this->assertDatabaseCount('companies', 1);
    }

    public function test_postgres_rejects_test_users_from_live_company_memberships(): void
    {
        if (\Illuminate\Support\Facades\DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The database trigger is PostgreSQL-specific.');
        }

        $company = Company::create(['name' => 'Live Membership Guard', 'is_active' => true, 'is_sandbox' => false]);
        Company::create([
            'name' => 'Allocated Preview Domain',
            'is_active' => true,
            'is_sandbox' => true,
            'preview_domain' => 'live-guard.test',
        ]);
        $user = User::create([
            'name' => 'Preview User',
            'email' => 'member@live-guard.test',
            'password' => 'initial-password',
        ]);

        try {
            \Illuminate\Support\Facades\DB::table('company_user')->insert([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'role_code' => 'staff',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            self::fail('A .test user must not join a live company.');
        } catch (QueryException $exception) {
            self::assertStringContainsString('cannot be associated with a live company', $exception->getMessage());
        }
    }

    public function test_postgres_allows_test_users_in_sandbox_companies(): void
    {
        if (\Illuminate\Support\Facades\DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The database trigger is PostgreSQL-specific.');
        }

        $company = Company::create(['name' => 'Sandbox Membership Guard', 'is_active' => true, 'is_sandbox' => true]);
        $user = User::create([
            'name' => 'Preview User',
            'email' => 'member@sandbox-guard.test',
            'password' => 'initial-password',
        ]);
        $user->forceFill(['is_sandbox_user' => true])->save();

        \Illuminate\Support\Facades\DB::table('company_user')->insert([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role_code' => 'staff',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        self::assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $user->id,
            'is_active' => true,
        ]);
    }

    public function test_postgres_rejects_removing_the_preview_identity_marker(): void
    {
        if (\Illuminate\Support\Facades\DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The preview identity marker trigger is PostgreSQL-specific.');
        }

        $user = User::create([
            'name' => 'Preview Marker User',
            'email' => 'marker-user@marker-guard.test',
            'password' => 'initial-password',
        ]);
        $user->forceFill(['is_sandbox_user' => true])->save();

        try {
            $user->forceFill(['is_sandbox_user' => false])->save();
            self::fail('A sandbox preview identity marker must not be removable.');
        } catch (QueryException $exception) {
            self::assertStringContainsString('cannot be removed', $exception->getMessage());
        }
    }

    public function test_postgres_prevents_promoting_a_company_while_preview_users_remain_members(): void
    {
        if (\Illuminate\Support\Facades\DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The preview company promotion trigger is PostgreSQL-specific.');
        }

        $company = Company::create([
            'name' => 'Preview Promotion Guard',
            'is_active' => true,
            'is_sandbox' => true,
            'preview_domain' => 'promotion-guard.test',
        ]);
        $user = User::create([
            'name' => 'Preview Promotion User',
            'email' => 'member@promotion-guard.test',
            'password' => 'initial-password',
        ]);
        $user->forceFill(['is_sandbox_user' => true])->save();

        \Illuminate\Support\Facades\DB::table('company_user')->insert([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role_code' => 'staff',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $company->forceFill(['is_sandbox' => false])->save();
            self::fail('A company with preview identities must not be promoted to live.');
        } catch (QueryException $exception) {
            self::assertStringContainsString('cannot be promoted to a live company', $exception->getMessage());
        }
    }

}
