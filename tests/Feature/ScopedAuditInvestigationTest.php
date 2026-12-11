<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ScopedAuditInvestigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_export_downloads_only_the_assigned_department_and_applies_filters(): void
    {
        $company = Company::create(['name' => 'Audit Export Co', 'is_active' => true]);
        $auditor = User::create([
            'name' => 'Inventory Export Auditor',
            'email' => 'inventory-export-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $auditor->companies()->attach($company->id, ['role_code' => 'audit_staff', 'is_active' => true]);

        DB::table('audit_events')->insert([
            [
                'company_id' => $company->id, 'event' => 'Inventory export QA event',
                'module_key' => 'inventory', 'submodule_key' => 'products', 'action_key' => 'update',
                'outcome' => 'completed', 'route_name' => 'inventory.products.update',
                'auditable_type' => 'Product', 'auditable_id' => 44,
                'before_data' => json_encode(['name' => 'Old QA Product']),
                'after_data' => json_encode(['actor_name' => 'Inventory Clerk', 'name' => 'New QA Product']),
                'created_at' => now(),
            ],
            [
                'company_id' => $company->id, 'event' => 'Finance export secret',
                'module_key' => 'finance', 'submodule_key' => 'payments', 'action_key' => 'create',
                'outcome' => 'completed', 'route_name' => 'finance.payments.store',
                'auditable_type' => 'Payment', 'auditable_id' => 44,
                'before_data' => null,
                'after_data' => json_encode(['actor_name' => 'Finance Clerk']),
                'created_at' => now(),
            ],
        ]);

        $response = $this->actingAs($auditor)
            ->withSession(['active_company_id' => $company->id])
            ->get(route('audit.inventory.export', ['q' => 'New QA Product']));

        $response->assertOk()->assertDownload('anerp-audit-inventory.csv');
        $csv = $response->streamedContent();
        self::assertStringContainsString('New QA Product', $csv);
        self::assertStringNotContainsString('Finance export secret', $csv);

        $this->actingAs($auditor)
            ->withSession(['active_company_id' => $company->id])
            ->get(route('audit.finance.export'))
            ->assertForbidden();
    }

    public function test_audit_staff_can_filter_only_the_department_assigned_to_their_role(): void
    {
        $company = Company::create(['name' => 'Audit Investigation Co', 'is_active' => true]);
        $auditor = User::create([
            'name' => 'Inventory Auditor',
            'email' => 'inventory-auditor-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $auditor->companies()->attach($company->id, [
            'role_code' => 'audit_staff',
            'is_active' => true,
        ]);

        $eventId = DB::table('audit_events')->insertGetId([
            'company_id' => $company->id,
            'user_id' => null,
            'event' => 'PUT inventory.products.update [completed]',
            'auditable_type' => 'inventory.products.update',
            'auditable_id' => 42,
            'module_key' => 'inventory',
            'submodule_key' => 'products',
            'action_key' => 'update',
            'outcome' => 'completed',
            'http_method' => 'PUT',
            'route_name' => 'inventory.products.update',
            'actor_role_code' => 'inventory_manager',
            'before_data' => json_encode(['name' => 'Old Product']),
            'after_data' => json_encode([
                'actor_name' => 'Inventory Clerk',
                'actor_email' => 'clerk@example.test',
                'request_payload' => ['name' => 'New Product'],
            ]),
            'created_at' => now(),
        ]);

        DB::table('audit_events')->insert([
            'company_id' => $company->id,
            'event' => 'POST finance.payments.store [completed]',
            'auditable_type' => 'finance.payments.store',
            'auditable_id' => 42,
            'module_key' => 'finance',
            'submodule_key' => 'payments',
            'action_key' => 'create',
            'outcome' => 'completed',
            'http_method' => 'POST',
            'route_name' => 'finance.payments.store',
            'actor_role_code' => 'finance_manager_ap',
            'after_data' => json_encode(['actor_name' => 'Finance Clerk']),
            'created_at' => now(),
        ]);

        $this->actingAs($auditor)
            ->withSession([
                'active_company_id' => $company->id,
            ])
            ->get(route('audit.inventory', [
                'q' => 'New Product',
                'actor' => 'Inventory Clerk',
                'role' => 'inventory_manager',
                'action' => 'update',
                'outcome' => 'completed',
                'record_id' => 42,
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('PUT inventory.products.update')
            ->assertSee('Inventory Clerk')
            ->assertSee('Old Product')
            ->assertDontSee('POST finance.payments.store');

        $this->actingAs($auditor)
            ->withSession(['active_company_id' => $company->id])
            ->get(route('audit.hr'))
            ->assertForbidden();
    }
}
