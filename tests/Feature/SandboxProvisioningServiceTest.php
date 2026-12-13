<?php
namespace Tests\Feature;
use App\Models\Company;
use App\Models\User;
use App\Services\SandboxProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        self::assertDatabaseMissing('sandbox_preview_sessions',['token_hash'=>$token]);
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
}