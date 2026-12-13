<?php

namespace App\Support;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CompanyAuthorizer
{
    public static function activeCompanyId(Request $request): int
    {
        $company = $request->attributes->get('activeCompany');
        abort_unless($company, 403, 'No active company selected.');

        return (int) $company->id;
    }

    public static function activeBranchId(Request $request): ?int
    {
        $companyId = self::activeCompanyId($request);
        $membership = $request->user()->companies()
            ->where('companies.id', $companyId)
            ->wherePivot('is_active', true)
            ->first();

        abort_unless($membership, 403, 'Active company membership is required.');

        // Operating-location permissions are local ERP access controls, not licences.
        $branchId = $membership->pivot->branch_id === null ? null : (int) $membership->pivot->branch_id;
        if ($branchId === null) {
            return null;
        }

        $validBranch = Branch::query()
            ->where('company_id', $companyId)
            ->whereKey($branchId)
            ->where('is_active', true)
            ->exists();

        abort_unless($validBranch, 403, 'Your assigned operating location is inactive or unavailable.');

        return $branchId;
    }

    public static function scopeToActiveBranch(Builder $query, Request $request, string $column = 'branch_id'): Builder
    {
        $branchId = self::activeBranchId($request);

        if ($branchId !== null) {
            $query->where($column, $branchId);
        }

        return $query;
    }

    public static function requireCompanyWideAccess(Request $request): void
    {
        $companyId = self::activeCompanyId($request);
        $membership = $request->user()->companies()
            ->where('companies.id', $companyId)
            ->wherePivot('is_active', true)
            ->first();

        abort_unless($membership, 403, 'Active company membership is required.');

        // Company IT administrators manage users and company settings across
        // every operating location covered by the company subscription.
        if (in_array($membership->pivot->role_code, ['owner', 'admin'], true)) {
            return;
        }

        abort_if(
            self::activeBranchId($request) !== null,
            403,
            'This operation is company-wide. Location-restricted users cannot access it.'
        );
    }

    public static function requireRole(Request $request, array $roles): void
    {
        $membership = $request->user()->companies()
            ->where('companies.id', self::activeCompanyId($request))
            ->wherePivot('is_active', true)
            ->first();

        abort_unless(
            $membership && in_array($membership->pivot->role_code, $roles, true),
            403,
            'You do not have permission to perform this action.'
        );
    }

    /**
     * All effective role codes for this company membership. The legacy pivot
     * role_code is always included as a compatibility fallback and primary
     * security role.
     *
     * @return list<string>
     */
    public static function activeRoleCodes(Request $request): array
    {
        $companyId = self::activeCompanyId($request);
        $membership = $request->user()->companies()
            ->where('companies.id', $companyId)
            ->wherePivot('is_active', true)
            ->first();
        abort_unless($membership, 403, 'Active company membership is required.');

        $fallback = (string) ($membership->pivot->role_code ?? '');
        $codes = app(\App\Services\CompanyUserRoleService::class)
            ->roleCodes(
                $companyId,
                (int) $request->user()->id,
                $fallback,
                $membership->pivot->branch_id === null ? null : (int) $membership->pivot->branch_id
            );

        // Owner/Admin elevation is only available through the legacy primary
        // role. A secondary assignment can never grant global administration.
        return array_values(array_filter($codes, static fn (string $code): bool =>
            !in_array($code, ['owner', 'admin'], true) || $code === $fallback
        ));
    }

    public static function hasRole(Request $request, string $roleCode): bool
    {
        return in_array($roleCode, self::activeRoleCodes($request), true);
    }

    /** @param list<string> $roleCodes */
    public static function hasAnyRole(Request $request, array $roleCodes): bool
    {
        return array_intersect(self::activeRoleCodes($request), $roleCodes) !== [];
    }

    public static function hasPermission(Request $request, string $permission): bool
    {
        $user = $request->user();
        if (!$user || !CompanyPermissionMap::isKnownPermission($permission)) {
            return false;
        }

        $companyId = self::activeCompanyId($request);
        $membership = $user->companies()
            ->where('companies.id', $companyId)
            ->wherePivot('is_active', true)
            ->first();
        $role = $membership?->pivot?->role_code;
        if (!$role) {
            return false;
        }

        if (in_array($role, ['owner', 'admin'], true)) {
            return true;
        }

        $roleCodes = self::activeRoleCodes($request);
        $rolePermissions = CompanyRoleService::effectivePermissionsForRoles($companyId, $roleCodes);

        $override = DB::table('company_user_permissions')
            ->where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->where('permission_code', $permission)
            ->value('effect');

        if ($override === 'deny') {
            return false;
        }

        if ($override === 'allow' && CompanyPermissionMap::isUserGrantable($permission)) {
            return true;
        }

        if (in_array('*', $rolePermissions, true) || in_array($permission, $rolePermissions, true)) {
            return true;
        }

        // CRUD Read is the canonical submodule-entry permission. The older
        // module.view codes remain aliases for compatibility with existing
        // controllers and links, so one role checkbox controls both checks.
        $readAlias = self::readPermissionAlias($permission);
        if ($readAlias !== null) {
            if (in_array('*', $rolePermissions, true) || in_array($readAlias, $rolePermissions, true)) {
                return true;
            }
        }

        // Legacy controller guards are department boundaries only; the exact
        // submodule and operation remain enforced by CompanyModuleCatalog.
        if (!CompanyPermissionMap::isUserGrantable($permission)) return false;
        $segments = explode('.', $permission);
        $legacyModule = $segments[0] ?? '';
        $verb = $segments[count($segments) - 1] ?? '';
        $moduleMap = ['warehouse' => 'inventory', 'stock' => 'inventory', 'purchasing' => 'procurement', 'accounting' => 'finance'];
        $module = $moduleMap[$legacyModule] ?? $legacyModule;
        if (!in_array($module, ['inventory','procurement','finance','sales','hr','payroll','reports','merchandising'], true)) return false;

        $permissions = $rolePermissions;
        if (in_array('*', $permissions, true)) return true;
        $actions = match ($verb) {
            'view' => ['read'],
            'create' => ['create'],
            'manage' => ['create','update','delete'],
            'receive','dispatch','submit','fulfill','transfer','reconcile' => ['update'],
            default => [],
        };
        foreach (CompanyModuleCatalog::all() as $moduleEntry) {
            if ($moduleEntry['key'] !== $module) continue;
            foreach ($moduleEntry['submodules'] as $submodule) {
                foreach ($actions as $action) {
                    if (in_array('crud.'.$module.'.'.$submodule['key'].'.'.$action, $permissions, true)) return true;
                }
                if ($verb === 'view') {
                    $canonicalView = $module . '.' . $submodule['key'] . '.view';
                    $legacyViews = $submodule['legacyView'] ?? [];
                    if (in_array($canonicalView, $permissions, true)
                        || (in_array($canonicalView, $submodule['view'] ?? [], true)
                            && array_intersect($legacyViews, $permissions) !== [])) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    private static function readPermissionAlias(string $permission): ?string
    {
        if (preg_match('/^crud\\.([a-z][a-z0-9_-]*)\\.([a-z][a-z0-9_-]*)\\.read$/', $permission, $match)) {
            return $match[1] . '.' . $match[2] . '.view';
        }
        if (preg_match('/^([a-z][a-z0-9_-]*)\\.([a-z][a-z0-9_-]*)\\.view$/', $permission, $match)) {
            return 'crud.' . $match[1] . '.' . $match[2] . '.read';
        }
        return null;
    }

    public static function hasAnyPermission(Request $request, array $permissions): bool
    {
        foreach ($permissions as $permission) if (self::hasPermission($request, $permission)) return true;
        return false;
    }

    public static function requireAnyPermission(Request $request, array $permissions): void
    {
        abort_unless(self::hasAnyPermission($request, $permissions), 403, 'Your company role has no access to these audit scopes.');
    }

    public static function requirePermission(Request $request, string $permission): void
    {
        abort_unless(
            self::hasPermission($request, $permission),
            403,
            'Your company role does not grant this permission.'
        );
    }
}
