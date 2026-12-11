<?php

namespace Tests\Feature;

use App\Http\Middleware\AuditCompanyActivity;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class AuditCreatedRecordCaptureTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_request_audits_the_persisted_company_record_not_only_the_form_payload(): void
    {
        $company = Company::create(['name' => 'Audit Create State Co', 'is_active' => true]);
        $user = User::create([
            'name' => 'Audit Operator',
            'email' => 'audit-create-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $user->companies()->attach($company->id, [
            'role_code' => 'owner',
            'is_active' => true,
        ]);

        $request = Request::create('/inventory/warehouses', 'POST', [
            'gross_pay' => 'K 8500.00',
            'bank_account_no' => '1234567890',
            'tax_file_number' => 'TIN-PRIVATE-001',
            'medical_diagnosis' => 'Private medical detail',
        ]);
        $request->attributes->set('activeCompany', $company);
        $this->actingAs($user);
        $request->setUserResolver(static fn () => $user);
        $request->setRouteResolver(static fn () => null);
        self::assertSame('POST', $request->method());
        self::assertSame('inventory/warehouses', $request->path());
        self::assertSame($user->id, $request->user()?->id);
        app()->instance('request', $request);

        $created = null;
        $queryBuilderBranchId = null;
        $response = app(AuditCompanyActivity::class)->handle(
            $request,
            static function () use ($company, $request, &$created, &$queryBuilderBranchId): Response {
                // The real HTTP kernel binds the active request in the
                // container. Rebind it explicitly for this direct middleware
                // test so the global Eloquent created listener sees the same
                // audit-capture context as the middleware.
                app()->instance('request', $request);
                self::assertSame($request, app('request'));
                self::assertTrue((bool) app('request')->attributes->get('anerp.audit.capture_created_models'));
                $created = Branch::create([
                    'company_id' => $company->id,
                    'code' => 'AUDIT-HQ',
                    'name' => 'Audited Head Office',
                    'is_active' => true,
                ]);

                // Exercise the query-builder path used by several ERP workflows.
                $queryBuilderBranchId = DB::table('branches')->insertGetId([
                    'company_id' => $company->id,
                    'code' => 'AUDIT-QB',
                    'name' => 'Query Builder Branch',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('branches')->where('id', $queryBuilderBranchId)->update([
                    'name' => 'Query Builder Branch Updated',
                    'updated_at' => now(),
                ]);
                app(\App\Services\CompanyAuditRecorder::class)->record(
                    $request,
                    'branches',
                    'update',
                    (int) $company->id,
                    null,
                    [(int) $queryBuilderBranchId],
                    ['name' => 'Query Builder Branch'],
                    ['name' => 'Query Builder Branch Updated'],
                    'audit-query-builder-fixture'
                );

                return new Response('created', 201);
            }
        );

        self::assertSame(201, $response->getStatusCode());
        self::assertNotNull($created);
        $event = DB::table('audit_events')
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->where('route_name', 'inventory/warehouses')
            ->latest('id')
            ->first();

        self::assertNotNull(
            $event,
            json_encode(DB::table('audit_events')->get(['id', 'company_id', 'user_id', 'route_name', 'http_method', 'event'])->all())
        );
        self::assertNull($event->before_data);
        $after = json_decode((string) $event->after_data, true);
        $key = 'created:branches:' . $created->id;

        self::assertSame((int) $created->id, (int) ($after['record_snapshot_metadata'][$key]['id'] ?? 0));
        self::assertSame('branches', $after['record_snapshot_metadata'][$key]['table'] ?? null);
        self::assertSame('AUDIT-HQ', $after['created_record_snapshots'][$key]['code'] ?? null);
        self::assertSame('Audited Head Office', $after['created_record_snapshots'][$key]['name'] ?? null);
        self::assertSame('[REDACTED]', $after['request_payload']['gross_pay'] ?? null);
        self::assertSame('[REDACTED]', $after['request_payload']['bank_account_no'] ?? null);
        self::assertSame('[REDACTED]', $after['request_payload']['tax_file_number'] ?? null);
        self::assertSame('[REDACTED]', $after['request_payload']['medical_diagnosis'] ?? null);

        $databaseWrites = $after['database_write_attempts'] ?? [];
        self::assertNotEmpty($databaseWrites);
        self::assertGreaterThanOrEqual(2, (int) ($after['database_write_attempt_count'] ?? 0));
        self::assertTrue(collect($databaseWrites)->contains(
            fn (array $write): bool => ($write['operation'] ?? null) === 'insert' && ($write['table'] ?? null) === 'branches'
        ));
        self::assertTrue(collect($databaseWrites)->contains(
            fn (array $write): bool => ($write['operation'] ?? null) === 'update' && ($write['table'] ?? null) === 'branches'
        ));
        self::assertStringNotContainsString('Query Builder Branch', json_encode($databaseWrites));
        self::assertStringNotContainsString('AUDIT-QB', json_encode($databaseWrites));

        $domainSnapshots = $after['domain_write_snapshots'] ?? [];
        self::assertCount(1, $domainSnapshots);
        self::assertSame('branches', $domainSnapshots[0]['table'] ?? null);
        self::assertSame('update', $domainSnapshots[0]['operation'] ?? null);
        self::assertSame([$queryBuilderBranchId], $domainSnapshots[0]['record_ids'] ?? []);
        self::assertSame('Query Builder Branch', $domainSnapshots[0]['before']['name'] ?? null);
        self::assertSame('Query Builder Branch Updated', $domainSnapshots[0]['after']['name'] ?? null);
        self::assertSame('audit-query-builder-fixture', $domainSnapshots[0]['reference'] ?? null);
    }
}
