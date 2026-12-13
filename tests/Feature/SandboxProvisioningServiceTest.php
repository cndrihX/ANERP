<?php
namespace Tests\Feature;
use App\Models\Company;
use App\Models\User;
use App\Services\SandboxProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
final class SandboxProvisioningServiceTest extends TestCase
{
    use RefreshDatabase;
    public function test_domain_allocator_suffixes_collisions_without_mutating_display_name(): void
    {
        Company::create(['name'=>'Acme Trading Limited','is_active'=>true,'is_sandbox'=>true,'preview_domain'=>'acme.test']);
        self::assertSame('acme-2.test',app(SandboxProvisioningService::class)->allocateDomain('Acme.test'));
        self::assertSame('acme-trading-limited.test',app(SandboxProvisioningService::class)->allocateDomain('Acme Trading Limited'));
    }
    public function test_preview_session_is_hash_only_scoped_and_revocable(): void
    {
        $c=Company::create(['name'=>'Preview','is_active'=>true,'is_sandbox'=>true,'preview_domain'=>'preview.test','sandbox_status'=>'active','sandbox_expires_at'=>now()->addDay()]);
        $u=User::create(['name'=>'Preview User','email'=>'user@preview.test','password'=>'initial-password']);
        DB::table('company_user')->insert(['company_id'=>$c->id,'user_id'=>$u->id,'role_code'=>'staff','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        $service=app(SandboxProvisioningService::class); $token=$service->issuePreviewSession((int)$c->id,(int)$u->id);
        app(\App\Http\Middleware\CompanyRlsContext::class)->runForCompany((int)$c->id, null, function () use ($token): void {
            self::assertDatabaseMissing('sandbox_preview_sessions', ['token_hash' => $token]);
            self::assertDatabaseHas('sandbox_preview_sessions', ['token_hash' => hash('sha256', $token)]);
        });
        self::assertSame((int)$c->id,$service->validatePreviewSession($token)['company_id']);
        $service->revokePreviewSession($token); self::assertNull($service->validatePreviewSession($token));
    }
    public function test_live_companies_cannot_issue_sandbox_sessions(): void
    {
        $c=Company::create(['name'=>'Live','is_active'=>true,'is_sandbox'=>false]);
        $u=User::create(['name'=>'Live User','email'=>'live@example.test','password'=>'initial-password']);
        DB::table('company_user')->insert(['company_id'=>$c->id,'user_id'=>$u->id,'role_code'=>'staff','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(SandboxProvisioningService::class)->issuePreviewSession((int)$c->id,(int)$u->id);
    }
    public function test_owner_scope_requires_stable_portal_references(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(SandboxProvisioningService::class)->provision(['name'=>'Test'],'','portal-company-ref');
    }

    public function test_provisioning_publishes_compiled_department_graph_and_issues_one_time_expiring_credentials(): void
    {
        $graph = [
            'schema_version' => 1,
            'nodes' => [
                ['id' => 'company', 'type' => 'company', 'label' => 'Compiler Preview'],
                ['id' => 'hq', 'type' => 'headquarters', 'label' => 'Headquarters', 'data' => ['code' => 'HQ', 'name' => 'Headquarters']],
                ['id' => 'operations', 'type' => 'department', 'label' => 'Operations', 'data' => ['code' => 'OPS', 'name' => 'Operations']],
            ],
            'edges' => [
                ['source' => 'company', 'target' => 'hq', 'type' => 'CONTAINS'],
                ['source' => 'company', 'target' => 'operations', 'type' => 'CONTAINS'],
            ],
        ];

        $result = app(SandboxProvisioningService::class)->provision(
            ['name' => 'Compiler Preview', 'graph' => $graph],
            'portal:compiler-user',
            'portal-company-compiler'
        );

        self::assertSame(1, (int) $result['published_version']);
        $companyId = (int) $result['company_id'];
        if (DB::connection()->getDriverName() === 'pgsql') {
            $role = DB::selectOne('SELECT rolsuper, rolbypassrls FROM pg_roles WHERE rolname = current_user');
            if (!($role->rolsuper ?? false) && !($role->rolbypassrls ?? false)) {
                self::assertSame(
                    0,
                    DB::table('company_departments')->where('company_id', $companyId)->count(),
                    'A non-bypass role must not read tenant departments after company context is cleared.'
                );
            }
        }

        app(\App\Http\Middleware\CompanyRlsContext::class)->runForCompany(
            $companyId,
            null,
            function () use ($companyId): void {
                $this->assertDatabaseHas('company_departments', [
                    'company_id' => $companyId,
                    'code' => 'OPS',
                    'name' => 'Operations',
                    'is_active' => true,
                ]);
            }
        );

        $credential = $result['initial_credentials'][0];
        $admin = User::where('email', $credential['email'])->firstOrFail();
        self::assertTrue((bool) $admin->must_change_password);
        self::assertNotNull($admin->password_expires_at);
        self::assertTrue($admin->password_expires_at->isFuture());
        self::assertTrue((bool) $admin->is_sandbox_user);
        self::assertTrue(Hash::check($credential['password'], $admin->password));
    }

    public function test_initial_credential_can_be_changed_and_clears_the_forced_change_flag(): void
    {
        $result = app(SandboxProvisioningService::class)->provision(
            ['name' => 'Password Change Preview'],
            'portal:password-user',
            'portal-company-password'
        );
        $credential = $result['initial_credentials'][0];
        $admin = User::where('email', $credential['email'])->firstOrFail();

        app(SandboxProvisioningService::class)->changeInitialPassword(
            (int) $admin->id,
            'A-New-Preview-Password-2026'
        );

        $admin->refresh();
        self::assertFalse((bool) $admin->must_change_password);
        self::assertNull($admin->password_expires_at);
        self::assertTrue(Hash::check('A-New-Preview-Password-2026', $admin->password));
        self::assertFalse(Hash::check($credential['password'], $admin->password));
    }

    public function test_initial_credential_expiry_prevents_password_change(): void
    {
        $result = app(SandboxProvisioningService::class)->provision(
            ['name' => 'Expired Credential Preview'],
            'portal:expired-user',
            'portal-company-expired'
        );
        $credential = $result['initial_credentials'][0];
        $admin = User::where('email', $credential['email'])->firstOrFail();
        $admin->forceFill(['password_expires_at' => now()->subSecond()])->save();

        $this->expectException(ValidationException::class);
        app(SandboxProvisioningService::class)->changeInitialPassword(
            (int) $admin->id,
            'A-New-Preview-Password-2026'
        );
    }

    public function test_five_active_sandboxes_are_enforced_for_the_same_portal_owner(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            Company::create([
                'name' => 'Owner A Sandbox ' . $i,
                'is_active' => true,
                'is_sandbox' => true,
                'sandbox_status' => 'active',
                'sandbox_expires_at' => now()->addDays(3),
                'portal_owner_subject' => 'portal:owner-a',
                'portal_owner_company_ref' => 'portal-company-a',
                'preview_domain' => 'owner-a-' . $i . '.test',
            ]);
        }

        $this->expectException(ValidationException::class);
        app(SandboxProvisioningService::class)->provision(
            ['name' => 'Owner A Overflow'],
            'portal:owner-a',
            'portal-company-a'
        );
    }

    public function test_sandbox_cap_and_company_scope_are_isolated_between_portal_owners(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            Company::create([
                'name' => 'Owner A Isolated Sandbox ' . $i,
                'is_active' => true,
                'is_sandbox' => true,
                'sandbox_status' => 'active',
                'sandbox_expires_at' => now()->addDays(3),
                'portal_owner_subject' => 'portal:owner-a-isolation',
                'portal_owner_company_ref' => 'portal-company-a-isolation',
                'preview_domain' => 'owner-a-isolation-' . $i . '.test',
            ]);
        }

        $result = app(SandboxProvisioningService::class)->provision(
            ['name' => 'Owner B Independent Sandbox'],
            'portal:owner-b',
            'portal-company-b'
        );

        $company = Company::findOrFail($result['company_id']);
        self::assertSame('portal:owner-b', $company->portal_owner_subject);
        self::assertSame('portal-company-b', $company->portal_owner_company_ref);
    }

}
