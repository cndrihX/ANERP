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
        $response = app(AuditCompanyActivity::class)->handle(
            $request,
            static function () use ($company, $request, &$created): Response {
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
    }
}
