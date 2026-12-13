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

    public function test_multi_role_and_escalation_tables_exist_after_clean_sqlite_migrations(): void
    {
        self::assertTrue(DB::getSchemaBuilder()->hasTable('company_user_roles'));
        self::assertTrue(DB::getSchemaBuilder()->hasTable('company_org_escalation_routes'));
        self::assertTrue(DB::getSchemaBuilder()->hasTable('company_org_architecture_versions'));
    }
}
