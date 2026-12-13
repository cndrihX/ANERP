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

    public function test_rls_middleware_continues_without_authenticated_user_on_supported_drivers(): void
    {
        self::assertContains(DB::connection()->getDriverName(), ['sqlite', 'pgsql']);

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

        $eventPolicy = DB::selectOne(
            "SELECT c.relrowsecurity, c.relforcerowsecurity FROM pg_class c WHERE c.oid = 'company_org_escalation_events'::regclass"
        );
        self::assertTrue((bool) $eventPolicy->relrowsecurity);
        self::assertTrue((bool) $eventPolicy->relforcerowsecurity);
        $policyCount = DB::selectOne(
            "SELECT COUNT(*) AS aggregate FROM pg_policies WHERE schemaname = current_schema() AND tablename = 'company_org_escalation_events' AND policyname = 'anerp_escalation_events_scope'"
        );
        self::assertSame(1, (int) $policyCount->aggregate);

        $company = \App\Models\Company::create(['name' => 'RLS scoped company', 'is_active' => true]);
        $otherCompany = \App\Models\Company::create(['name' => 'RLS foreign company', 'is_active' => true]);
        $user = \App\Models\User::create([
            'name' => 'RLS User',
            'email' => 'rls-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);

        $context = app(CompanyRlsContext::class);
        $branchIds = $context->runForCompany((int) $company->id, null, function () use ($company, $user): array {
            $branchOne = (int) DB::table('branches')->insertGetId([
                'company_id' => $company->id,
                'code' => 'RLS-BR1',
                'name' => 'Branch One',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $branchTwo = (int) DB::table('branches')->insertGetId([
                'company_id' => $company->id,
                'code' => 'RLS-BR2',
                'name' => 'Branch Two',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('company_user_roles')->insert([
                [
                    'company_id' => $company->id, 'user_id' => $user->id, 'role_code' => 'branch_one_role',
                    'branch_id' => $branchOne, 'is_primary' => true, 'is_active' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ],
                [
                    'company_id' => $company->id, 'user_id' => $user->id, 'role_code' => 'branch_two_role',
                    'branch_id' => $branchTwo, 'is_primary' => false, 'is_active' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ],
            ]);
            return [$branchOne, $branchTwo];
        });

        $branchOne = $branchIds[0];
        $user->companies()->attach($company->id, ['role_code' => 'viewer', 'branch_id' => $branchOne, 'is_active' => true]);

        $request = Request::create('/company/organization-architecture');
        $request->setUserResolver(static fn () => $user);
        $session = app('session.store');
        $session->put('active_company_id', (int) $company->id);
        $request->setLaravelSession($session);

        $middleware = app(CompanyRlsContext::class);
        $response = $middleware->handle($request, function () use ($company, $otherCompany) {
            self::assertSame(
                2,
                DB::table('branches')->where('company_id', $company->id)->count()
            );
            self::assertSame(
                0,
                DB::table('branches')->where('company_id', $otherCompany->id)->count()
            );
            self::assertSame(
                1,
                DB::table('company_user_roles')->where('role_code', 'branch_one_role')->count()
            );
            self::assertSame(
                0,
                DB::table('company_user_roles')->where('role_code', 'branch_two_role')->count()
            );

            return response('scoped');
        });

        self::assertSame('scoped', $response->getContent());
        self::assertSame('', (string) DB::selectOne("SELECT current_setting('anerp.company_id', true) AS tenant")->tenant);
    }

    public function test_tenant_wrapper_executes_callback_and_clears_postgres_context(): void
    {
        $driver = DB::connection()->getDriverName();
        $result = app(CompanyRlsContext::class)->runForCompany(
            999,
            null,
            static function () use ($driver): string {
                if ($driver === 'pgsql') {
                    $context = DB::selectOne("SELECT current_setting('anerp.company_id', true) AS company_id");
                    self::assertSame('999', $context->company_id);
                }

                return 'tenant-work-completed';
            }
        );

        self::assertSame('tenant-work-completed', $result);
        if ($driver === 'pgsql') {
            $context = DB::selectOne("SELECT current_setting('anerp.company_id', true) AS company_id");
            self::assertSame('', $context->company_id);
        }
    }

    public function test_multi_role_and_escalation_tables_exist_after_clean_sqlite_migrations(): void
    {
        self::assertTrue(DB::getSchemaBuilder()->hasTable('company_user_roles'));
        self::assertTrue(DB::getSchemaBuilder()->hasTable('company_org_escalation_routes'));
        self::assertTrue(DB::getSchemaBuilder()->hasTable('company_org_escalation_events'));
        self::assertTrue(DB::getSchemaBuilder()->hasTable('company_org_architecture_versions'));
    }
    public function test_sqlite_audit_events_remain_append_only(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite trigger behavior is checked by the SQLite compatibility job.');
        }

        $id = (int) DB::table('audit_events')->insertGetId([
            'event' => 'SQLite append-only test',
            'created_at' => now(),
        ]);

        try {
            DB::table('audit_events')->where('id', $id)->update(['event' => 'mutated']);
            self::fail('SQLite audit-event UPDATE must be rejected.');
        } catch (\\Illuminate\\Database\\QueryException $exception) {
            self::assertStringContainsString('append-only', strtolower($exception->getMessage()));
        }

        try {
            DB::table('audit_events')->where('id', $id)->delete();
            self::fail('SQLite audit-event DELETE must be rejected.');
        } catch (\\Illuminate\\Database\\QueryException $exception) {
            self::assertStringContainsString('append-only', strtolower($exception->getMessage()));
        }

        self::assertDatabaseHas('audit_events', ['id' => $id, 'event' => 'SQLite append-only test']);
    }

}
