<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\InventoryLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InventoryValuationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_select_valuation_policy_before_stock_activity(): void
    {
        [$owner, $company] = $this->fixture();

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->post(route('inventory.costing.update'), ['valuation_method' => 'fifo'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('inventory_valuation_settings', [
            'company_id' => $company->id,
            'valuation_method' => 'fifo',
            'updated_by' => $owner->id,
        ]);
    }

    public function test_valuation_policy_cannot_change_after_stock_movements_exist(): void
    {
        [$owner, $company, $product, $warehouse] = $this->fixture();
        InventoryLedger::record($company->id, $warehouse->id, $product->id, 'opening', 10, 5, $owner->id);

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->post(route('inventory.costing.update'), ['valuation_method' => 'fifo'])
            ->assertSessionHasErrors('valuation_method');

        $this->assertDatabaseMissing('inventory_valuation_settings', [
            'company_id' => $company->id,
            'valuation_method' => 'fifo',
        ]);
        $this->assertDatabaseHas('inventory_cost_balances', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity_on_hand' => '10.000',
            'inventory_value' => '50.00',
        ]);
    }

    private function fixture(): array
    {
        $company = Company::create(['name' => 'Valuation Policy Co', 'is_active' => true]);
        $owner = User::create([
            'name' => 'Inventory Owner',
            'email' => 'valuation-owner-'.uniqid().'@example.test',
            'password' => 'password',
        ]);
        $owner->forceFill([
            'mfa_enabled_at' => now(),
            'mfa_secret' => 'test-encrypted-secret',
        ])->save();
        $owner->companies()->attach($company->id, ['role_code' => 'owner', 'is_active' => true]);

        $branch = Branch::create([
            'company_id' => $company->id, 'code' => 'HQ', 'name' => 'Head Office', 'is_active' => true,
        ]);
        $warehouse = Warehouse::create([
            'company_id' => $company->id, 'branch_id' => $branch->id,
            'code' => 'WH-VAL', 'name' => 'Valuation Warehouse', 'is_active' => true,
        ]);
        $product = Product::create([
            'company_id' => $company->id, 'sku' => 'VAL-'.uniqid(),
            'name' => 'Valuation Test Product', 'unit' => 'each',
            'standard_cost' => 5, 'selling_price' => 8, 'track_stock' => true,
            'is_active' => true,
        ]);

        return [$owner, $company, $product, $warehouse];
    }

    private function companySession(User $user, Company $company): array
    {
        return [
            'active_company_id' => $company->id,
            'mfa_verified_user_id' => $user->id,
        ];
    }
}
