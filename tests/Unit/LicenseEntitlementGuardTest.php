<?php

namespace Tests\Unit;

use App\Services\LicenseEntitlementGuard;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class LicenseEntitlementGuardTest extends TestCase
{
    public function test_included_modules_are_allowed_and_unlicensed_modules_fail_closed(): void
    {
        $guard = new LicenseEntitlementGuard();
        $entitlements = ['enabledModules' => ['finance', 'hr', 'inventory']];

        $guard->assertModuleAllowed($entitlements, '/finance/journals');
        $guard->assertModuleAllowed($entitlements, '/payroll/runs');
        $guard->assertModuleAllowed($entitlements, '/inventory/products');

        $this->expectException(ValidationException::class);
        $guard->assertModuleAllowed($entitlements, '/sales/orders');
    }

    public function test_warehouse_routes_accept_inventory_blueprints_and_core_governance_is_not_module_gated(): void
    {
        $this->expectNotToPerformAssertions();
        $guard = new LicenseEntitlementGuard();
        $guard->assertModuleAllowed(['enabledModules' => ['inventory']], '/warehouse/replenishment');
        $guard->assertModuleAllowed(['enabledModules' => ['finance']], '/audit');
        $guard->assertModuleAllowed(['enabledModules' => ['finance']], '/company/users');
    }

    public function test_quantity_entitlements_are_enforced_at_the_inclusive_limit(): void
    {
        $guard = new LicenseEntitlementGuard();
        $entitlements = ['maxUsers' => 3, 'maxBranches' => 1, 'maxWarehouses' => 2];

        $guard->assertCapacity($entitlements, 'maxUsers', 3);
        $guard->assertCapacity($entitlements, 'maxBranches', 1);
        $guard->assertCapacity($entitlements, 'maxWarehouses', 2);

        $this->expectException(ValidationException::class);
        $guard->assertCapacity($entitlements, 'maxUsers', 4);
    }

    public function test_graph_branch_and_warehouse_counts_cannot_exceed_the_signed_limits(): void
    {
        $guard = new LicenseEntitlementGuard();
        $guard->assertGraphWithinEntitlements(
            ['maxBranches' => 1, 'maxWarehouses' => 1],
            ['nodes' => [
                ['type' => 'company'], ['type' => 'headquarters'],
                ['type' => 'branch'], ['type' => 'warehouse'],
            ]],
        );

        $this->expectException(ValidationException::class);
        $guard->assertGraphWithinEntitlements(
            ['maxBranches' => 1, 'maxWarehouses' => 1],
            ['nodes' => [
                ['type' => 'company'], ['type' => 'headquarters'],
                ['type' => 'branch'], ['type' => 'branch'], ['type' => 'warehouse'],
            ]],
        );
    }

    public function test_missing_signed_module_and_quantity_claims_fail_closed(): void
    {
        $guard = new LicenseEntitlementGuard();

        try {
            $guard->assertModuleAllowed([], '/finance');
            self::fail('A commercial entitlement list must be present.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }

        $this->expectException(ValidationException::class);
        $guard->assertCapacity([], 'maxUsers', 1);
    }
}
