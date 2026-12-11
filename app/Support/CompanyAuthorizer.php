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

        return CompanyPermissionMap::allows($role, $permission, $companyId);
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
