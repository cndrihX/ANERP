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
use Tests\TestCase;

final class StockCountApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_count_requires_independent_approval_and_posts_variance(): void
    {
        [$company, $warehouse, $product, $creator, $approver] = $this->fixture();
        InventoryLedger::record($company->id, $warehouse->id, $product->id, 'opening', 10, 5, $creator->id);

        $this->actingAs($creator)->withSession($this->sessionData($company, $creator))
            ->post(route('inventory.counts.store'), [
                'warehouse_id' => $warehouse->id,
                'count_date' => '2026-11-28',
                'lines' => [['product_id' => $product->id, 'counted_quantity' => 8.5]],
            ])->assertRedirect();

        $countId = (int) \DB::table('stock_counts')->value('id');
        $this->assertDatabaseHas('stock_count_lines', [
            'stock_count_id' => $countId, 'system_quantity' => 10,
            'counted_quantity' => 8.5, 'variance_quantity' => -1.5,
        ]);
        $createdAudit = DB::table('audit_events')->where('company_id', $company->id)
            ->where('auditable_type', 'inventory.counts.store')->latest('id')->first();
        self::assertNotNull($createdAudit);
        $createdAfter = json_decode((string) $createdAudit->after_data, true, 512, JSON_THROW_ON_ERROR);
        $createdSnapshot = collect($createdAfter['domain_write_snapshots'] ?? [])
            ->firstWhere('table', 'stock_counts');
        self::assertSame('insert', $createdSnapshot['operation'] ?? null);
        self::assertSame('draft', $createdSnapshot['after']['status'] ?? null);
        self::assertSame(1, $createdSnapshot['after']['line_count'] ?? null);
        self::assertSame(-1.5, $createdSnapshot['after']['variance_quantity_total'] ?? null);

        $this->actingAs($creator)->withSession($this->sessionData($company, $creator))
            ->post(route('inventory.counts.submit', $countId))->assertRedirect();

        $this->actingAs($creator)->withSession($this->sessionData($company, $creator))
            ->post(route('inventory.counts.approve', $countId))->assertForbidden();

        $this->actingAs($approver)->withSession($this->sessionData($company, $approver))
            ->post(route('inventory.counts.approve', $countId))->assertRedirect();

        $this->assertDatabaseHas('stock_counts', ['id' => $countId, 'status' => 'posted', 'approved_by' => $approver->id]);
        $approvedAudit = DB::table('audit_events')->where('company_id', $company->id)
            ->where('auditable_type', 'inventory.counts.approve')->latest('id')->first();
        self::assertNotNull($approvedAudit);
        $approvedAfter = json_decode((string) $approvedAudit->after_data, true, 512, JSON_THROW_ON_ERROR);
        $approvedSnapshot = collect($approvedAfter['domain_write_snapshots'] ?? [])
            ->firstWhere('table', 'stock_counts');
        self::assertSame('approve', $approvedSnapshot['operation'] ?? null);
        self::assertSame('posted', $approvedSnapshot['after']['status'] ?? null);
        self::assertSame(1, $approvedSnapshot['after']['inventory_movements_posted'] ?? null);
        $this->assertDatabaseHas('stock_movements', [
            'company_id' => $company->id, 'warehouse_id' => $warehouse->id,
            'product_id' => $product->id, 'movement_type' => 'adjustment_out',
            'quantity' => 1.5, 'reference_type' => 'stock_count', 'reference_id' => $countId,
        ]);
        $this->assertSame(8.5, InventoryLedger::onHand($company->id, $warehouse->id, $product->id));
    }

    public function test_stock_count_approval_rejects_stock_that_changed_after_capture(): void
    {
        [$company, $warehouse, $product, $creator, $approver] = $this->fixture();
        InventoryLedger::record($company->id, $warehouse->id, $product->id, 'opening', 10, 5, $creator->id);

        $this->actingAs($creator)->withSession($this->sessionData($company, $creator))
            ->post(route('inventory.counts.store'), [
                'warehouse_id' => $warehouse->id,
                'count_date' => '2026-11-28',
                'lines' => [['product_id' => $product->id, 'counted_quantity' => 9]],
            ])->assertRedirect();
        $countId = (int) \DB::table('stock_counts')->value('id');

        $this->actingAs($creator)->withSession($this->sessionData($company, $creator))
            ->post(route('inventory.counts.submit', $countId))->assertRedirect();
        InventoryLedger::record($company->id, $warehouse->id, $product->id, 'issue', 1, 5, $creator->id);

        $this->actingAs($approver)->withSession($this->sessionData($company, $approver))
            ->post(route('inventory.counts.approve', $countId))
            ->assertSessionHasErrors('count');

        $this->assertDatabaseHas('stock_counts', ['id' => $countId, 'status' => 'submitted']);
    }

    public function test_stock_count_initializes_weighted_average_from_legacy_movements_before_cost_snapshot(): void
    {
        [$company, $warehouse, $product, $creator, $approver] = $this->fixture();

        StockMovement::create([
            'company_id' => $company->id, 'warehouse_id' => $warehouse->id,
            'product_id' => $product->id, 'movement_type' => 'opening',
            'quantity' => 10, 'unit_cost' => 5, 'occurred_at' => '2026-11-01 09:00:00',
            'created_by' => $creator->id,
        ]);
        StockMovement::create([
            'company_id' => $company->id, 'warehouse_id' => $warehouse->id,
            'product_id' => $product->id, 'movement_type' => 'purchase_receipt',
            'quantity' => 10, 'unit_cost' => 10, 'occurred_at' => '2026-11-02 09:00:00',
            'created_by' => $creator->id,
        ]);

        $this->actingAs($creator)->withSession($this->sessionData($company, $creator))
            ->post(route('inventory.counts.store'), [
                'warehouse_id' => $warehouse->id,
                'count_date' => '2026-11-28',
                'lines' => [['product_id' => $product->id, 'counted_quantity' => 20]],
            ])->assertRedirect()->assertSessionHasNoErrors();

        $countLine = DB::table('stock_count_lines')->first();
        self::assertSame('7.5000', $countLine->unit_cost);

        $this->assertDatabaseHas('inventory_cost_balances', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity_on_hand' => '20.000',
            'inventory_value' => '150.00',
            'average_unit_cost' => '7.5000',
            'is_initialized' => true,
        ]);
    }

    private function fixture(): array
    {
        $company = Company::create(['name' => 'Stock Count Co', 'is_active' => true]);
        $branch = Branch::create(['company_id' => $company->id, 'code' => 'LAE', 'name' => 'Lae', 'is_active' => true]);
        $warehouse = Warehouse::create(['company_id' => $company->id, 'branch_id' => $branch->id, 'code' => 'WH-COUNT', 'name' => 'Count Warehouse']);
        $product = Product::create([
            'company_id' => $company->id, 'sku' => 'COUNT-'.uniqid(),
            'name' => 'Count Product', 'unit' => 'each', 'standard_cost' => 5,
            'selling_price' => 8, 'track_stock' => true,
        ]);
        $creator = $this->owner($company, 'creator');
        $approver = $this->owner($company, 'approver');
        return [$company, $warehouse, $product, $creator, $approver];
    }

    private function owner(Company $company, string $suffix): User
    {
        $user = User::create([
            'name' => 'Stock Count '.$suffix,
            'email' => $suffix.'-'.uniqid().'@example.test',
            'password' => 'password',
        ]);
        $user->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'encrypted-test-secret'])->save();
        $user->companies()->attach($company->id, ['role_code' => 'owner', 'is_active' => true]);
        return $user;
    }

    private function sessionData(Company $company, User $user): array
    {
        return ['active_company_id' => $company->id, 'mfa_verified_user_id' => $user->id];
    }
}
