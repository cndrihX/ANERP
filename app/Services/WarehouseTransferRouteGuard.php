<?php

namespace App\Services;

use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WarehouseTransferRouteGuard
{
    /**
     * Require a published, active warehouse-to-warehouse route. The only
     * bypass is the separately permissioned inventory.transfer.route.override.
     */
    public function assertAllowed(
        Request $request,
        int $companyId,
        int $sourceWarehouseId,
        int $destinationWarehouseId
    ): void {
        if ($sourceWarehouseId === $destinationWarehouseId) {
            throw ValidationException::withMessages([
                'to_warehouse_id' => 'Source and destination warehouses must be different.',
            ]);
        }

        $route = DB::table('company_branch_transfer_routes')
            ->where('company_id', $companyId)
            ->where('source_warehouse_id', $sourceWarehouseId)
            ->where('destination_warehouse_id', $destinationWarehouseId)
            ->where('is_active', true)
            ->first();

        if ($route) {
            return;
        }

        if (CompanyAuthorizer::hasPermission($request, 'inventory.transfer.route.override')) {
            app(CompanyAuditRecorder::class)->record(
                $request,
                'company_branch_transfer_routes',
                'insert',
                $companyId,
                CompanyAuthorizer::activeBranchId($request),
                [$sourceWarehouseId, $destinationWarehouseId],
                null,
                [
                    'route_override' => true,
                    'source_warehouse_id' => $sourceWarehouseId,
                    'destination_warehouse_id' => $destinationWarehouseId,
                    'actor_user_id' => (int) $request->user()->id,
                ],
                'warehouse-transfer-route-override'
            );
            return;
        }

        throw ValidationException::withMessages([
            'route' => 'This warehouse transfer is not configured as an active organization route. Ask an administrator to publish the route or grant the dedicated route-override permission.',
        ]);
    }
}
