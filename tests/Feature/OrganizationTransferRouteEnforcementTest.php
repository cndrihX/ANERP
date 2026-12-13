<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OrganizationTransferRouteEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_transfer_requires_active_route_and_dispatch_rechecks_it(): void
    {
        [$company, $branch, $source, $destination, $product] = $this->inventoryFixture();
        $creator = $this->operator($company, $branch, ['inventory.transfer']);
        $dispatcher = $this->operator($company, $branch, ['inventory.transfer']);

        $payload = [
            'from_warehouse_id' => $source->id,
            'to_warehouse_id' => $destination->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_cost' => 2,
        ];

        $this->actingAs($creator)->withSession($this->sessionData($company, $creator))
            ->post(route('inventory.movements.transfer'), $payload)
            ->assertRedirect()->assertSessionHasErrors('route');
        self::assertDatabaseCount('stock_transfers', 0);

        $routeId = (int) DB::table('company_branch_transfer_routes')->insertGetId([
            'company_id' => $company->id,
            'source_warehouse_id' => $source->id,
            'destination_warehouse_id' => $destination->id,
            'is_active' => false,
            'estimated_days' => 1,
            'created_by' => $creator->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($creator)->withSession($this->sessionData($company, $creator))
            ->post(route('inventory.movements.transfer'), $payload)
            ->assertRedirect()->assertSessionHasErrors('route');
        self::assertDatabaseCount('stock_transfers', 0);

        DB::table('company_branch_transfer_routes')->where('id', $routeId)
            ->update(['is_active' => true, 'updated_at' => now()]);

        $this->actingAs($creator)->withSession($this->sessionData($company, $creator))
            ->post(route('inventory.movements.transfer'), $payload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $transferId = (int) DB::table('stock_transfers')->where('company_id', $company->id)->value('id');
        self::assertGreaterThan(0, $transferId);

        DB::table('company_branch_transfer_routes')->where('id', $routeId)
            ->update(['is_active' => false, 'updated_at' => now()]);

        $this->actingAs($dispatcher)->withSession($this->sessionData($company, $dispatcher))
            ->post(route('inventory.transfers.dispatch', $transferId))
            ->assertRedirect()->assertSessionHasErrors('route');
        self::assertDatabaseHas('stock_transfers', [
            'id' => $transferId,
            'status' => 'pending_dispatch',
        ]);
    }

    public function test_explicit_route_override_permission_can_create_unconfigured_transfer(): void
    {
        [$company, $branch, $source, $destination, $product] = $this->inventoryFixture();
        $operator = $this->operator($company, $branch, [
            'inventory.transfer',
            'inventory.transfer.route.override',
        ]);

        $this->actingAs($operator)->withSession($this->sessionData($company, $operator))
            ->post(route('inventory.movements.transfer'), [
                'from_warehouse_id' => $source->id,
                'to_warehouse_id' => $destination->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'unit_cost' => 2,
            ])
            ->assertRedirect()->assertSessionHasNoErrors();

        self::assertDatabaseHas('stock_transfers', [
            'company_id' => $company->id,
            'from_warehouse_id' => $source->id,
            'to_warehouse_id' => $destination->id,
            'status' => 'pending_dispatch',
        ]);
    }

    public function test_replenishment_transfer_uses_the_same_published_route_guard(): void
    {
        [$company, $branch, $source, $destination, $product] = $this->inventoryFixture();
        $operator = $this->operator($company, $branch, ['inventory.transfer']);

        DB::table('warehouse_replenishment_levels')->insert([
            'company_id' => $company->id,
            'warehouse_id' => $destination->id,
            'product_id' => $product->id,
            'minimum_stock' => 0,
            'maximum_stock' => 10,
            'reorder_point' => 5,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('stock_movements')->insert([
            'company_id' => $company->id,
            'warehouse_id' => $source->id,
            'product_id' => $product->id,
            'movement_type' => 'opening',
            'quantity' => 10,
            'unit_cost' => 2,
            'occurred_at' => now(),
            'created_by' => $operator->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = [
            'warehouse_id' => $destination->id,
            'source_warehouse_id' => $source->id,
            'lines' => [
                $product->id => ['product_id' => $product->id, 'quantity' => 10],
            ],
        ];

        $this->actingAs($operator)->withSession($this->sessionData($company, $operator))
            ->post(route('inventory.replenishment.transfer'), $payload)
            ->assertRedirect()->assertSessionHasErrors('route');
        self::assertDatabaseCount('stock_transfers', 0);

        DB::table('company_branch_transfer_routes')->insert([
            'company_id' => $company->id,
            'source_warehouse_id' => $source->id,
            'destination_warehouse_id' => $destination->id,
            'is_active' => true,
            'estimated_days' => 1,
            'created_by' => $operator->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($operator)->withSession($this->sessionData($company, $operator))
            ->post(route('inventory.replenishment.transfer'), $payload)
            ->assertRedirect()->assertSessionHasNoErrors();

        self::assertDatabaseHas('stock_transfers', [
            'company_id' => $company->id,
            'from_warehouse_id' => $source->id,
            'to_warehouse_id' => $destination->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'status' => 'pending_dispatch',
        ]);
    }

    private function inventoryFixture(): array
    {
        $company = Company::create(['name' => 'Transfer Route Co', 'is_active' => true]);
        $branch = Branch::create([
            'company_id' => $company->id,
            'code' => 'HQ',
            'name' => 'Headquarters',
            'is_active' => true,
        ]);
        $source = Warehouse::create([
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'code' => 'WH-SRC',
            'name' => 'Source warehouse',
            'is_active' => true,
        ]);
        $destination = Warehouse::create([
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'code' => 'WH-DST',
            'name' => 'Destination warehouse',
            'is_active' => true,
        ]);
        $product = Product::create([
            'company_id' => $company->id,
            'sku' => 'SKU-' . uniqid(),
            'name' => 'Transfer product',
            'unit' => 'each',
            'standard_cost' => 2,
            'selling_price' => 4,
            'track_stock' => true,
            'is_active' => true,
        ]);

        return [$company, $branch, $source, $destination, $product];
    }

    private function operator(Company $company, Branch $branch, array $permissions): User
    {
        $user = User::create([
            'name' => 'Warehouse operator',
            'email' => 'warehouse-operator-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $user->companies()->attach($company->id, [
            'role_code' => 'viewer',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $roleCode = 'warehouse_operator_' . strtolower(bin2hex(random_bytes(3)));
        DB::table('company_roles')->insert([
            'company_id' => $company->id,
            'role_code' => $roleCode,
            'name' => 'Warehouse Operator',
            'permissions' => json_encode($permissions),
            'is_system' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('company_user_roles')->insert([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role_code' => $roleCode,
            'branch_id' => $branch->id,
            'is_primary' => false,
            'is_active' => true,
            'org_graph_managed' => false,
            'assigned_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    private function sessionData(Company $company, User $user): array
    {
        return [
            'active_company_id' => $company->id,
            'mfa_verified_user_id' => $user->id,
        ];
    }
}
