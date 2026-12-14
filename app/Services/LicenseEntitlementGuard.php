<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LicenseEntitlementGuard
{
    public function assertRequestModuleAllowed(Request $request): void
    {
        if ($request->attributes->get('anerpCommercialLicense') !== true) {
            return;
        }

        $claims = $request->attributes->get('anerpLicense');
        if (!is_array($claims) || !is_array($claims['entitlements'] ?? null)) {
            abort(403, 'The signed commercial licence does not contain usable entitlements.');
        }

        $this->assertModuleAllowed($claims['entitlements'], $request->path());
    }

    /**
     * @param array<string, mixed> $entitlements
     */
    public function assertModuleAllowed(array $entitlements, string $path): void
    {
        $segments = array_values(array_filter(explode('/', trim($path, '/')), static fn ($part) => $part !== ''));
        if (($segments[0] ?? null) === 'api') {
            $segments = array_slice($segments, (($segments[1] ?? null) === 'v1') ? 2 : 1);
        }
        $root = strtolower((string) ($segments[0] ?? ''));

        // Audit, reporting and company administration are baseline governance
        // capabilities; only optional industry modules are gated here.
        $moduleOptions = match ($root) {
            'finance', 'accounting', 'banking', 'gst' => ['finance'],
            'hr', 'payroll', 'people', 'leave', 'attendance' => ['hr', 'payroll', 'hr_payroll'],
            'inventory', 'stock' => ['inventory'],
            'warehouse', 'warehouses', 'logistics', 'dispatch', 'receiving' => ['warehouse', 'inventory'],
            'procurement', 'purchasing', 'purchase-orders', 'suppliers', 'imports' => ['procurement'],
            'sales', 'pos', 'retail' => ['sales', 'retail', 'pos'],
            'merchandising' => ['merchandising'],
            default => [],
        };

        if ($moduleOptions === []) {
            return;
        }

        $enabled = $entitlements['enabledModules'] ?? null;
        if (!is_array($enabled)) {
            throw ValidationException::withMessages(['licence' => 'The signed licence is missing its enabled-module list.']);
        }
        $enabled = array_map(static fn ($value) => strtolower(trim((string) $value)), $enabled);
        if (in_array('*', $enabled, true)) {
            return;
        }
        if (array_intersect($moduleOptions, $enabled) === []) {
            throw ValidationException::withMessages([
                'licence' => 'This module is not included in the installed ANERP licence. Contact your ANERP administrator to request an entitlement upgrade.',
            ]);
        }
    }

    /**
     * @param array<string, mixed> $entitlements
     */
    public function assertCapacity(array $entitlements, string $key, int $requestedCount): void
    {
        $rawLimit = $entitlements[$key] ?? null;
        if (!is_int($rawLimit) && !(is_string($rawLimit) && ctype_digit($rawLimit))) {
            throw ValidationException::withMessages(['licence' => "The signed licence is missing a valid {$key} limit."]);
        }
        $limit = (int) $rawLimit;
        if ($limit < 0 || $requestedCount < 0) {
            throw ValidationException::withMessages(['licence' => "The signed licence contains an invalid {$key} limit."]);
        }
        if ($requestedCount > $limit) {
            $labels = ['maxUsers' => 'active users', 'maxBranches' => 'branches', 'maxWarehouses' => 'warehouses'];
            $label = $labels[$key] ?? 'resources';
            throw ValidationException::withMessages([
                'licence' => "This licence allows up to {$limit} {$label}. Reduce the requested quantity or obtain an entitlement upgrade.",
            ]);
        }
    }

    /**
     * @param array<string, mixed> $graph
     * @param array<string, mixed> $entitlements
     */
    public function assertGraphWithinEntitlements(array $entitlements, array $graph): void
    {
        $nodes = is_array($graph['nodes'] ?? null) ? $graph['nodes'] : [];
        $branches = 0;
        $warehouses = 0;
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }
            $type = strtolower((string) ($node['type'] ?? ''));
            if ($type === 'branch') {
                $branches++;
            } elseif ($type === 'warehouse') {
                $warehouses++;
            }
        }

        $this->assertCapacity($entitlements, 'maxBranches', $branches);
        $this->assertCapacity($entitlements, 'maxWarehouses', $warehouses);
    }

    public function assertGraphForRequest(Request $request, array $graph): void
    {
        if ($request->attributes->get('anerpCommercialLicense') !== true) {
            return;
        }
        $claims = $request->attributes->get('anerpLicense');
        if (!is_array($claims) || !is_array($claims['entitlements'] ?? null)) {
            abort(403, 'The signed commercial licence does not contain usable entitlements.');
        }
        $this->assertGraphWithinEntitlements($claims['entitlements'], $graph);
    }

    public function assertUserCapacityFor(Request $request, int $companyId): void
    {
        $entitlements = $this->commercialEntitlements($request);
        if ($entitlements === null) {
            return;
        }
        $activeUsers = (int) DB::table('company_user')
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->count();
        $this->assertCapacity($entitlements, 'maxUsers', $activeUsers + 1);
    }

    public function assertWarehouseCapacityFor(Request $request, int $companyId): void
    {
        $entitlements = $this->commercialEntitlements($request);
        if ($entitlements === null) {
            return;
        }
        $activeWarehouses = (int) DB::table('warehouses')
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->count();
        $this->assertCapacity($entitlements, 'maxWarehouses', $activeWarehouses + 1);
    }

    private function commercialEntitlements(Request $request): ?array
    {
        if ($request->attributes->get('anerpCommercialLicense') !== true) {
            return null;
        }
        $claims = $request->attributes->get('anerpLicense');
        if (!is_array($claims) || !is_array($claims['entitlements'] ?? null)) {
            abort(403, 'The signed commercial licence does not contain usable entitlements.');
        }
        return $claims['entitlements'];
    }
}
