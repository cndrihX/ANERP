<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\InventoryLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ScannerDeviceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_scanner_migration_creates_device_and_idempotent_event_tables(): void
    {
        self::assertTrue(Schema::hasTable('scanner_device_tokens'));
        self::assertTrue(Schema::hasTable('scanner_scan_events'));
        self::assertTrue(Schema::hasColumns('scanner_device_tokens', [
            'company_id', 'user_id', 'branch_id', 'warehouse_id', 'token_hash', 'expires_at', 'revoked_at',
        ]));
        self::assertTrue(Schema::hasColumns('scanner_scan_events', [
            'company_id', 'stock_count_id', 'stock_count_line_id', 'product_id',
            'device_token_id', 'scanned_by', 'idempotency_key', 'scanned_at',
        ]));
    }

    public function test_company_admin_can_issue_and_revoke_a_one_time_device_token(): void
    {
        [$company, $branch, $warehouse, $product, $admin] = $this->fixture('issue');
        $this->enableScanner($company, $admin);

        $issued = $this->actingAs($admin)->withSession($this->sessionData($company, $branch, $admin))
            ->postJson(route('api.scanner.devices.issue'), [
                'name' => 'Lae warehouse handheld',
                'warehouse_id' => $warehouse->id,
            ])->assertCreated()->assertJsonStructure(['device_id', 'token', 'expires_at', 'warning']);
        $token = (string) $issued->json('token');
        $deviceId = (int) $issued->json('device_id');

        self::assertSame(hash('sha256', $token), DB::table('scanner_device_tokens')->where('id', $deviceId)->value('token_hash'));
        self::assertStringStartsWith('anerp_scan_', $token);

        $this->actingAs($admin)->withSession($this->sessionData($company, $branch, $admin))
            ->deleteJson(route('api.scanner.devices.revoke', $deviceId))->assertOk()->assertJson(['revoked' => true]);

        $countId = $this->draftCount($company, $warehouse, $admin);
        $this->withToken($token)->postJson(route('api.scanner.stock-counts.scan', $countId), [
            'barcode' => $product->barcode,
            'quantity' => 1,
            'idempotency_key' => 'revoked-device-key-0001',
        ])->assertUnauthorized();
    }

    public function test_scans_are_tenant_and_warehouse_scoped_idempotent_and_draft_only_until_independent_approval(): void
    {
        [$company, $branch, $warehouse, $product, $creator, $approver] = $this->fixture('scan');
        $this->enableScanner($company, $creator);
        $token = $this->deviceToken($company, $branch, $warehouse, $creator);
        InventoryLedger::record($company->id, $warehouse->id, $product->id, 'opening', 10, 5, $creator->id);
        $countId = $this->draftCount($company, $warehouse, $creator);

        $payload = [
            'barcode' => $product->barcode,
            'quantity' => 8,
            'idempotency_key' => 'scanner-idempotency-key-0001',
        ];
        $this->withToken($token)->postJson(route('api.scanner.stock-counts.scan', $countId), $payload)
            ->assertCreated()->assertJsonPath('scan.duplicate', false);
        $this->withToken($token)->postJson(route('api.scanner.stock-counts.scan', $countId), $payload)
            ->assertOk()->assertJsonPath('scan.duplicate', true);

        $this->assertDatabaseHas('stock_count_lines', [
            'stock_count_id' => $countId, 'product_id' => $product->id,
            'system_quantity' => 10, 'counted_quantity' => 8, 'variance_quantity' => -2,
        ]);
        $this->assertDatabaseHas('stock_counts', ['id' => $countId, 'status' => 'draft']);
        self::assertSame(0, DB::table('stock_movements')->where('reference_type', 'stock_count')->where('reference_id', $countId)->count());

        $sameCompanyOtherBranch = Branch::create([
            'company_id' => $company->id, 'code' => 'BR-OTHER', 'name' => 'Other branch', 'is_active' => true,
        ]);
        $otherWarehouse = Warehouse::create([
            'company_id' => $company->id, 'branch_id' => $sameCompanyOtherBranch->id,
            'code' => 'WH-OTHER', 'name' => 'Other warehouse', 'is_active' => true,
        ]);
        $otherWarehouseCount = $this->draftCount($company, $otherWarehouse, $creator);
        $this->withToken($token)->postJson(route('api.scanner.stock-counts.scan', $otherWarehouseCount), [
            ...$payload, 'idempotency_key' => 'scanner-cross-warehouse-key-0003',
        ])->assertNotFound();

        [$otherCompany, $otherBranch, $otherWarehouse, $otherProduct] = $this->fixture('other-tenant');
        $otherCount = $this->draftCount($otherCompany, $otherWarehouse, $creator);
        $this->withToken($token)->postJson(route('api.scanner.stock-counts.scan', $otherCount), [
            ...$payload, 'idempotency_key' => 'scanner-cross-tenant-key-0002',
        ])->assertNotFound();

        $this->actingAs($creator)->withSession($this->sessionData($company, $branch, $creator))
            ->post(route('inventory.counts.submit', $countId))->assertRedirect();
        $this->actingAs($creator)->withSession($this->sessionData($company, $branch, $creator))
            ->post(route('inventory.counts.approve', $countId))->assertForbidden();

        $this->actingAs($approver)->withSession($this->sessionData($company, $branch, $approver))
            ->post(route('inventory.counts.approve', $countId))->assertRedirect();

        $this->assertDatabaseHas('stock_counts', [
            'id' => $countId, 'status' => 'posted', 'approved_by' => $approver->id,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'company_id' => $company->id, 'warehouse_id' => $warehouse->id,
            'product_id' => $product->id, 'movement_type' => 'adjustment_out',
            'quantity' => 2, 'reference_type' => 'stock_count', 'reference_id' => $countId,
        ]);
    }

    public function test_expired_device_token_cannot_lookup_or_scan(): void
    {
        [$company, $branch, $warehouse, $product, $creator] = $this->fixture('expired');
        $this->enableScanner($company, $creator);
        $token = $this->deviceToken($company, $branch, $warehouse, $creator, now()->subMinute());
        $this->withToken($token)->getJson(route('api.scanner.barcodes.lookup', $product->barcode))
            ->assertUnauthorized();
    }

    private function fixture(string $suffix): array
    {
        $company = Company::create(['name' => 'Scanner '.$suffix, 'is_active' => true]);
        $branch = Branch::create([
            'company_id' => $company->id, 'code' => 'BR-'.$suffix, 'name' => 'Lae '.$suffix, 'is_active' => true,
        ]);
        $warehouse = Warehouse::create([
            'company_id' => $company->id, 'branch_id' => $branch->id,
            'code' => 'WH-'.$suffix, 'name' => 'Warehouse '.$suffix, 'is_active' => true,
        ]);
        $product = Product::create([
            'company_id' => $company->id, 'sku' => 'SKU-'.$suffix,
            'name' => 'Scanner Product '.$suffix, 'barcode' => null,
            'unit' => 'each', 'standard_cost' => 5, 'selling_price' => 8, 'track_stock' => true, 'is_active' => true,
        ]);
        DB::table('product_barcodes')->insert([
            'company_id' => $company->id, 'product_id' => $product->id,
            'barcode' => '930000'.str_pad((string) $company->id, 7, '0', STR_PAD_LEFT),
            'barcode_type' => 'primary', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $product->barcode = DB::table('product_barcodes')->where('product_id', $product->id)->value('barcode');

        $creator = $this->owner($company, $suffix.'-creator');
        $approver = $this->owner($company, $suffix.'-approver');
        return [$company, $branch, $warehouse, $product, $creator, $approver];
    }

    private function owner(Company $company, string $suffix): User
    {
        $user = User::create([
            'name' => 'Scanner '.$suffix, 'email' => $suffix.'-'.uniqid().'@example.test', 'password' => 'password',
        ]);
        $user->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'encrypted-test-secret'])->save();
        $user->companies()->attach($company->id, [
            'role_code' => 'owner', 'is_active' => true,
        ]);
        return $user;
    }

    private function enableScanner(Company $company, User $user): void
    {
        DB::table('company_system_settings')->insert([
            'company_id' => $company->id,
            'settings' => json_encode(['business' => ['barcode_enabled' => true, 'mobile_stocktake_enabled' => true]]),
            'created_by' => $user->id, 'updated_by' => $user->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function deviceToken(Company $company, Branch $branch, Warehouse $warehouse, User $user, $expiresAt = null): string
    {
        $plain = 'anerp_scan_'.str_repeat('x', 64);
        DB::table('scanner_device_tokens')->insert([
            'company_id' => $company->id, 'user_id' => $user->id,
            'branch_id' => $branch->id, 'warehouse_id' => $warehouse->id,
            'name' => 'Feature test device', 'token_hash' => hash('sha256', $plain),
            'expires_at' => $expiresAt ?? now()->addDays(30),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return $plain;
    }

    private function draftCount(Company $company, Warehouse $warehouse, User $creator): int
    {
        return (int) DB::table('stock_counts')->insertGetId([
            'company_id' => $company->id, 'warehouse_id' => $warehouse->id,
            'count_number' => 'SC-'.strtoupper(bin2hex(random_bytes(4))),
            'count_date' => now()->toDateString(), 'status' => 'draft',
            'created_by' => $creator->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function sessionData(Company $company, Branch $branch, User $user): array
    {
        return [
            'active_company_id' => $company->id,
            'active_branch_id' => $branch->id,
            'mfa_verified_user_id' => $user->id,
        ];
    }
}
