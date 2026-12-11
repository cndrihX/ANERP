<?php

namespace Tests\Feature;

use App\Http\Middleware\AuditCompanyActivity;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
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

    public function test_query_builder_raw_cte_delete_truncate_and_rolled_back_writes_are_audited_without_values(): void
    {
        $company = Company::create(['name' => 'Audit SQL Coverage Co', 'is_active' => true]);
        $user = User::create([
            'name' => 'SQL Audit Operator',
            'email' => 'audit-sql-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $user->companies()->attach($company->id, [
            'role_code' => 'owner',
            'is_active' => true,
        ]);

        Schema::create('audit_write_probe', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('label');
        });

        $request = Request::create('/finance/audit-write-probe', 'POST');
        $request->attributes->set('activeCompany', $company);
        $this->actingAs($user);
        $request->setUserResolver(static fn () => $user);
        $request->setRouteResolver(static fn () => null);
        self::assertSame($user->id, $request->user()?->id);
        app()->instance('request', $request);

        $rollbackRowPersisted = true;
        $response = app(AuditCompanyActivity::class)->handle(
            $request,
            static function () use ($company, $request, &$rollbackRowPersisted): Response {
                app()->instance('request', $request);

                $id = DB::table('audit_write_probe')->insertGetId([
                    'company_id' => $company->id,
                    'label' => 'query-builder-insert',
                ]);
                DB::table('audit_write_probe')->where('id', $id)->update([
                    'label' => 'query-builder-update',
                ]);
                DB::table('audit_write_probe')->where('id', $id)->delete();

                // A writable CTE is valid PostgreSQL SQL but cannot be mapped
                // safely to one target table by the lightweight observer.
                DB::select(
                    'WITH inserted AS (
                        INSERT INTO audit_write_probe (company_id, label)
                        VALUES (?, ?)
                        RETURNING id
                    ) SELECT id FROM inserted',
                    [$company->id, 'cte-insert']
                );

                try {
                    DB::transaction(function () use ($company): void {
                        DB::table('audit_write_probe')->insert([
                            'company_id' => $company->id,
                            'label' => 'rolled-back-write',
                        ]);
                        throw new \RuntimeException('rollback audit fixture');
                    });
                } catch (\RuntimeException) {
                    // The statement executed, but its enclosing transaction did not commit.
                }
                $rollbackRowPersisted = DB::table('audit_write_probe')
                    ->where('label', 'rolled-back-write')->exists();

                DB::statement('TRUNCATE TABLE audit_write_probe');

                return new Response('audited', 200);
            }
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($rollbackRowPersisted);

        $event = DB::table('audit_events')
            ->where('company_id', $company->id)
            ->where('route_name', 'finance/audit-write-probe')
            ->latest('id')
            ->first();
        self::assertNotNull(
            $event,
            json_encode(DB::table('audit_events')
                ->where('company_id', $company->id)
                ->latest('id')
                ->limit(5)
                ->get(['id', 'user_id', 'route_name', 'http_method', 'event'])
                ->all())
        );
        self::assertSame((int) $user->id, (int) $event->user_id);

        $after = json_decode((string) $event->after_data, true);
        $writes = $after['database_write_attempts'] ?? [];
        $has = static fn (string $operation, ?string $table): bool => collect($writes)->contains(
            static fn (array $write): bool => ($write['operation'] ?? null) === $operation
                && ($write['table'] ?? null) === $table
        );

        self::assertTrue($has('insert', 'audit_write_probe'));
        self::assertTrue($has('update', 'audit_write_probe'));
        self::assertTrue($has('delete', 'audit_write_probe'));
        self::assertTrue($has('truncate', 'audit_write_probe'));
        self::assertTrue($has('unparsed_write', null));
        self::assertGreaterThanOrEqual(2, (int) ($after['database_write_attempt_count'] ?? 0));
        self::assertStringNotContainsString('query-builder-insert', json_encode($writes));
        self::assertStringNotContainsString('cte-insert', json_encode($writes));
        self::assertStringNotContainsString('rolled-back-write', json_encode($writes));
        self::assertSame(
            'Query-builder and raw SQL mutation attempts are listed by table and operation using value-free fingerprints. A query may later be rolled back; this is not proof of a committed row change. Row-level before/after snapshots still require Eloquent binding or an explicit audited domain hook.',
            $after['database_write_coverage_note'] ?? null
        );
    }


}
