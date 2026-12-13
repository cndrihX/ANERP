<?php

namespace Tests\Feature;

use App\Http\Middleware\CompanyRlsContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CompanyRlsContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_rls_context_middleware_is_safe_noop_on_sqlite(): void
    {
        self::assertSame('sqlite', DB::connection()->getDriverName());

        $request = Request::create('/company/organization-architecture');
        $middleware = app(CompanyRlsContext::class);
        $called = false;

        $response = $middleware->handle($request, function () use (&$called) {
            $called = true;
            return response('continued');
        });

        self::assertTrue($called);
        self::assertSame('continued', $response->getContent());
    }

    public function test_postgres_rls_is_enabled_and_context_scopes_tenant_rows_when_role_is_not_a_bypass_role(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL RLS integration test only runs on PostgreSQL.');
        }

        $role = DB::selectOne(
            "SELECT rolsuper, rolbypassrls FROM pg_roles WHERE rolname = current_user"
        );
        if (($role->rolsuper ?? false) || ($role->rolbypassrls ?? false)) {
            $this->markTestSkipped('The configured PostgreSQL test role bypasses RLS; use a non-superuser application role to verify policies.');
        }

        $enabled = DB::selectOne(
            "SELECT c.relrowsecurity, c.relforcerowsecurity FROM pg_class c WHERE c.oid = 'branches'::regclass"
        );
        self::assertTrue((bool) $enabled->relrowsecurity);
        self::assertTrue((bool) $enabled->relforcerowsecurity);

        $company = \App\Models\Company::create(['name' => 'RLS scoped company', 'is_active' => true]);
        $otherCompany = \App\Models\Company::create(['name' => 'RLS foreign company', 'is_active' => true]);
        $user = \App\Models\User::create([
            'name' => 'RLS User',
            'email' => 'rls-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $user->companies()->attach($company->id, ['role_code' => 'viewer', 'is_active' => true]);

        $request = Request::create('/company/organization-architecture');
        $request->setUserResolver(static fn () => $user);
        $session = app('session.store');
        $session->put('active_company_id', (int) $company->id);
        $request->setLaravelSession($session);

        $middleware = app(CompanyRlsContext::class);
        $response = $middleware->handle($request, function () use ($company, $otherCompany) {
            DB::table('branches')->insert([
                'company_id' => $company->id,
                'code' => 'RLS-OWN',
                'name' => 'Own branch',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            self::assertSame(
                1,
                DB::table('branches')->where('company_id', $company->id)->count()
            );
            self::assertSame(
                0,
                DB::table('branches')->where('company_id', $otherCompany->id)->count()
            );

            return response('scoped');
        });

        self::assertSame('scoped', $response->getContent());
        self::assertSame('', (string) DB::selectOne("SELECT current_setting('anerp.company_id', true) AS tenant")->tenant);
    }

    public function test_multi_role_and_escalation_tables_exist_after_clean_sqlite_migrations(): void
    {
        self::assertTrue(DB::getSchemaBuilder()->hasTable('company_user_roles'));
        self::assertTrue(DB::getSchemaBuilder()->hasTable('company_org_escalation_routes'));
        self::assertTrue(DB::getSchemaBuilder()->hasTable('company_org_architecture_versions'));
    }
}
