<?php

namespace App\Http\Controllers;

use App\Services\InventoryCostingService;
use App\Support\CompanyAuthorizer;
use App\Support\CompanyPermissionMap;
use App\Support\InventoryLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class BarcodeScannerApiController extends Controller
{
    private function assertScannerEnabled(int $companyId): void
    {
        $raw = DB::table('company_system_settings')->where('company_id', $companyId)->value('settings');
        $settings = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $business = $settings['business'] ?? [];
        abort_unless(!empty($business['barcode_enabled']) && !empty($business['mobile_stocktake_enabled']),
            409, 'Enable barcode scanning and mobile stocktake in Company System Settings before using scanner devices.');
    }

    public function managementPage(Request $request): \Illuminate\Contracts\View\View
    {
        CompanyAuthorizer::requirePermission($request, 'inventory.barcode.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $devices = DB::table('scanner_device_tokens as t')
            ->leftJoin('warehouses as w', 'w.id', '=', 't.warehouse_id')
            ->where('t.company_id', $companyId)
            ->select('t.id', 't.name', 't.branch_id', 't.warehouse_id', 'w.name as warehouse_name',
                't.last_used_at', 't.expires_at', 't.revoked_at', 't.created_at')
            ->orderByDesc('t.created_at')->limit(100)->get();
        $warehouses = DB::table('warehouses')->where('company_id', $companyId)
            ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'branch_id']);
        return view('companies.scanner-devices', compact('devices', 'warehouses'));
    }

    public function devices(Request $request): JsonResponse
    {
        CompanyAuthorizer::requirePermission($request, 'inventory.barcode.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $devices = DB::table('scanner_device_tokens as t')
            ->join('warehouses as w', 'w.id', '=', 't.warehouse_id')
            ->where('t.company_id', $companyId)
            ->select('t.id', 't.name', 't.branch_id', 't.warehouse_id', 'w.name as warehouse_name',
                't.last_used_at', 't.expires_at', 't.revoked_at', 't.created_at')
            ->orderByDesc('t.created_at')->limit(100)->get();
        return response()->json(['devices' => $devices]);
    }
    public function issue(Request $request): JsonResponse
    {
        CompanyAuthorizer::requirePermission($request, 'inventory.barcode.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $this->assertScannerEnabled($companyId);
        $branchId = CompanyAuthorizer::activeBranchId($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where(
                fn ($query) => $query->where('company_id', $companyId)->where('is_active', true)
                    ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            )],
        ]);

        $plainToken = 'anerp_scan_' . Str::random(64);
        $id = DB::table('scanner_device_tokens')->insertGetId([
            'company_id' => $companyId,
            'user_id' => (int) $request->user()->id,
            'branch_id' => $branchId,
            'warehouse_id' => (int) $data['warehouse_id'],
            'name' => $data['name'],
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addDays(90),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'device_id' => $id,
            'token' => $plainToken,
            'expires_at' => now()->addDays(90)->toIso8601String(),
            'warning' => 'Store this token securely. It is shown only once. Revoke and replace it if exposed.',
        ], 201);
    }

    private function device(Request $request): object
    {
        $plain = (string) $request->bearerToken();
        abort_unless(strlen($plain) >= 32 && strlen($plain) <= 160, 401, 'A valid scanner device bearer token is required.');

        $device = DB::table('scanner_device_tokens as t')
            ->join('companies as c', 'c.id', '=', 't.company_id')
            ->join('company_user as cu', function ($join) {
                $join->on('cu.company_id', '=', 't.company_id')->on('cu.user_id', '=', 't.user_id');
            })
            ->where('t.token_hash', hash('sha256', $plain))
            ->whereNull('t.revoked_at')
            ->where('t.expires_at', '>', now())
            ->where('c.is_active', true)
            ->where('cu.is_active', true)
            ->where(function ($query) {
                $query->whereNull('cu.access_expires_at')->orWhere('cu.access_expires_at', '>', now());
            })
            ->whereRaw('(cu.branch_id IS NULL OR cu.branch_id = t.branch_id)')
            ->select('t.*', 'cu.role_code')
            ->first();

        abort_unless($device, 401, 'Scanner device token is invalid, expired or revoked.');
        $this->assertScannerEnabled((int) $device->company_id);
        abort_unless(CompanyPermissionMap::allows((string) $device->role_code, 'inventory.barcode.manage', (int) $device->company_id),
            403, 'The linked user no longer has barcode-scanning permission.');

        DB::table('scanner_device_tokens')->where('id', $device->id)->update(['last_used_at' => now(), 'updated_at' => now()]);
        return $device;
    }

    public function lookup(Request $request, string $barcode): JsonResponse
    {
        $device = $this->device($request);
        $row = DB::table('product_barcodes as b')
            ->join('products as p', 'p.id', '=', 'b.product_id')
            ->where('b.company_id', $device->company_id)
            ->where('b.barcode', $barcode)
            ->where('p.company_id', $device->company_id)
            ->where('p.is_active', true)
            ->select('p.id', 'p.sku', 'p.name', 'p.unit', 'b.barcode', 'b.barcode_type')
            ->first();

        abort_unless($row, 404, 'Barcode was not found in this company catalogue.');
        return response()->json(['product' => $row, 'warehouse_id' => (int) $device->warehouse_id]);
    }

    public function scan(Request $request, int $stockCount): JsonResponse
    {
        $device = $this->device($request);
        $data = $request->validate([
            'barcode' => ['required', 'string', 'max:120'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'idempotency_key' => ['required', 'string', 'min:12', 'max:120'],
        ]);

        $result = DB::transaction(function () use ($device, $data, $stockCount) {
            $count = DB::table('stock_counts')->where('id', $stockCount)
                ->where('company_id', $device->company_id)
                ->where('warehouse_id', $device->warehouse_id)
                ->where('status', 'draft')->lockForUpdate()->first();
            abort_unless($count, 404, 'Draft stock count was not found in the device warehouse.');

            $existing = DB::table('scanner_scan_events')->where('company_id', $device->company_id)
                ->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return ['duplicate' => true, 'event_id' => (int) $existing->id];
            }

            $barcode = DB::table('product_barcodes')->where('company_id', $device->company_id)
                ->where('barcode', $data['barcode'])->first();
            abort_unless($barcode, 404, 'Barcode was not found in this company catalogue.');

            $product = DB::table('products')->where('id', $barcode->product_id)
                ->where('company_id', $device->company_id)->where('is_active', true)->lockForUpdate()->first();
            abort_unless($product, 404, 'The scanned product is inactive or outside this company.');

            $line = DB::table('stock_count_lines')->where('stock_count_id', $stockCount)
                ->where('product_id', $product->id)->lockForUpdate()->first();
            if (!$line) {
                $systemQuantity = InventoryLedger::onHand((int) $device->company_id, (int) $device->warehouse_id, (int) $product->id);
                app(InventoryCostingService::class)->initializeBalance(
                    (int) $device->company_id, (int) $device->warehouse_id, (int) $product->id
                );
                $averageCost = DB::table('inventory_cost_balances')->where('company_id', $device->company_id)
                    ->where('warehouse_id', $device->warehouse_id)->where('product_id', $product->id)->value('average_unit_cost');
                $lineId = DB::table('stock_count_lines')->insertGetId([
                    'stock_count_id' => $stockCount, 'product_id' => $product->id,
                    'system_quantity' => $systemQuantity, 'counted_quantity' => 0,
                    'variance_quantity' => 0, 'unit_cost' => $averageCost ?? $product->standard_cost ?? 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $line = DB::table('stock_count_lines')->where('id', $lineId)->lockForUpdate()->first();
            }

            $counted = round((float) $line->counted_quantity + (float) $data['quantity'], 3);
            $variance = round($counted - (float) $line->system_quantity, 3);
            DB::table('stock_count_lines')->where('id', $line->id)->update([
                'counted_quantity' => $counted, 'variance_quantity' => $variance, 'updated_at' => now(),
            ]);

            $eventId = DB::table('scanner_scan_events')->insertGetId([
                'company_id' => $device->company_id, 'stock_count_id' => $stockCount,
                'stock_count_line_id' => $line->id, 'product_id' => $product->id,
                'device_token_id' => $device->id, 'scanned_by' => $device->user_id,
                'barcode' => $data['barcode'], 'quantity' => $data['quantity'],
                'idempotency_key' => $data['idempotency_key'], 'scanned_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return ['duplicate' => false, 'event_id' => $eventId, 'sku' => $product->sku,
                'product' => $product->name, 'counted_quantity' => $counted, 'variance_quantity' => $variance];
        });

        return response()->json(['scan' => $result], $result['duplicate'] ? 200 : 201);
    }

    public function revoke(Request $request, int $device): JsonResponse
    {
        CompanyAuthorizer::requirePermission($request, 'inventory.barcode.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $updated = DB::table('scanner_device_tokens')->where('id', $device)
            ->where('company_id', $companyId)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
        abort_unless($updated, 404, 'Active scanner device was not found.');
        return response()->json(['revoked' => true]);
    }
}
