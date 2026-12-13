<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class CompanyUserRoleService
{
    /**
     * The legacy company_user.role_code remains the primary-role fallback.
     * Additional active roles are unioned only for ordinary permission checks.
     */
    public function roleCodes(
        int $companyId,
        int $userId,
        ?string $fallbackRole = null,
        ?int $membershipBranchId = null
    ): array {
        $roles = [];
        if (Schema::hasTable('company_user_roles')) {
            $query = DB::table('company_user_roles')
                ->where('company_id', $companyId)
                ->where('user_id', $userId)
                ->where('is_active', true)
                ->where(function ($scope) use ($membershipBranchId): void {
                    $scope->whereNull('branch_id');
                    if ($membershipBranchId !== null) $scope->orWhere('branch_id', $membershipBranchId);
                })
                ->orderByDesc('is_primary');

            $roles = $query->pluck('role_code')
                ->map(static fn ($code): string => (string) $code)
                ->all();
        }

        if ($fallbackRole !== null && $fallbackRole !== '') {
            array_unshift($roles, $fallbackRole);
        }

        $roles = array_values(array_unique(array_filter($roles, static fn (string $code): bool => $code !== '')));
        if ($roles === [] || !Schema::hasTable('company_roles')) return $roles;

        // A deactivated tenant role must stop authorizing immediately even if
        // an old membership assignment row remains for audit/history.
        $existing = DB::table('company_roles')
            ->where('company_id', $companyId)
            ->whereIn('role_code', $roles)
            ->pluck('is_active', 'role_code');

        return array_values(array_filter($roles, static function (string $code) use ($existing): bool {
            return !$existing->has($code) || (bool) $existing->get($code);
        }));
    }

    public function assign(
        int $companyId,
        int $userId,
        string $roleCode,
        ?int $branchId,
        int $actorUserId,
        bool $makePrimary = false
    ): void {
        $role = DB::table('company_roles')
            ->where('company_id', $companyId)
            ->where('role_code', $roleCode)
            ->where('is_active', true)
            ->first();

        if (!$role) {
            throw ValidationException::withMessages(['graph' => "Role {$roleCode} is not active in this company."]);
        }
        if (in_array($roleCode, ['owner', 'admin'], true)) {
            throw ValidationException::withMessages(['graph' => 'Owner and Administrator are protected primary security roles and cannot be assigned as secondary roles.']);
        }

        $membership = DB::table('company_user')
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->first();

        if (!$membership) {
            throw ValidationException::withMessages(['graph' => 'The employee must have an existing company membership before a role can be assigned.']);
        }
        if ($branchId !== null && !DB::table('branches')->where('company_id', $companyId)->where('id', $branchId)->exists()) {
            throw ValidationException::withMessages(['graph' => 'The role assignment branch does not belong to this company.']);
        }
        $actorMembership = DB::table('company_user')
            ->where('company_id', $companyId)
            ->where('user_id', $actorUserId)
            ->where('is_active', true)
            ->first();
        $actorRole = (string) ($actorMembership->role_code ?? '');
        if ($branchId === null && !in_array($actorRole, ['owner', 'admin'], true)) {
            throw ValidationException::withMessages(['graph' => 'Only an Owner or Administrator may assign company-wide, unscoped membership.']);
        }
        if (!in_array($actorRole, ['owner', 'admin'], true)
            && (($membership->branch_id === null && $branchId !== null)
                || ($membership->branch_id !== null && (int) $membership->branch_id !== (int) $branchId))) {
            throw ValidationException::withMessages(['graph' => 'Changing or widening an existing membership branch scope requires Owner or Administrator authority.']);
        }

        if (!Schema::hasTable('company_user_roles')) {
            // Safe compatibility path for a legacy schema before migration.
            DB::table('company_user')->where('company_id', $companyId)->where('user_id', $userId)->update([
                'role_code' => $roleCode,
                'branch_id' => $branchId,
                'updated_at' => now(),
            ]);
            return;
        }

        // A membership created after the migration may not yet have its
        // legacy primary role mirrored into the multi-role table. Backfill it
        // before adding a secondary assignment so the compatibility role is
        // never silently replaced by the first secondary role.
        $legacyPrimaryCode = (string) ($membership->role_code ?? '');
        if ($legacyPrimaryCode !== '') {
            $legacyPrimary = DB::table('company_user_roles')
                ->where('company_id', $companyId)
                ->where('user_id', $userId)
                ->where('role_code', $legacyPrimaryCode)
                ->first();
            if (!$legacyPrimary) {
                DB::table('company_user_roles')->insert([
                    'company_id' => $companyId,
                    'user_id' => $userId,
                    'role_code' => $legacyPrimaryCode,
                    'branch_id' => $membership->branch_id,
                    'is_primary' => !$makePrimary,
                    'is_active' => true,
                    'org_graph_managed' => false,
                    'assigned_by' => $actorUserId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } elseif (!$makePrimary && $legacyPrimary->is_active) {
                DB::table('company_user_roles')->where('id', $legacyPrimary->id)->update([
                    'is_primary' => true,
                    'updated_at' => now(),
                ]);
            }
        }

        if ($makePrimary) {
            DB::table('company_user_roles')->where('company_id', $companyId)->where('user_id', $userId)->update([
                'is_primary' => false,
                'updated_at' => now(),
            ]);
        }

        $existingAssignment = DB::table('company_user_roles')
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->where('role_code', $roleCode)
            ->first();

        $assignmentValues = [
            'branch_id' => $branchId,
            'is_primary' => $makePrimary,
            'is_active' => true,
            'org_graph_managed' => true,
            'assigned_by' => $actorUserId,
            'updated_at' => now(),
        ];
        if ($existingAssignment) {
            DB::table('company_user_roles')->where('id', $existingAssignment->id)->update($assignmentValues);
        } else {
            DB::table('company_user_roles')->insert($assignmentValues + [
                'company_id' => $companyId,
                'user_id' => $userId,
                'role_code' => $roleCode,
                'created_at' => now(),
            ]);
        }

        $primary = DB::table('company_user_roles')
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->where('is_primary', true)
            ->first();

        if (!$primary) {
            // A legacy membership role remains primary unless the graph
            // explicitly identifies a different primary assignment.
            $fallback = DB::table('company_user_roles')
                ->where('company_id', $companyId)
                ->where('user_id', $userId)
                ->where('role_code', $membership->role_code)
                ->where('is_active', true)
                ->first();
            if ($fallback) {
                DB::table('company_user_roles')->where('id', $fallback->id)->update(['is_primary' => true, 'updated_at' => now()]);
                $primary = $fallback;
            } else {
                DB::table('company_user_roles')->where('company_id', $companyId)->where('user_id', $userId)->update(['is_primary' => false]);
                DB::table('company_user_roles')->where('company_id', $companyId)->where('user_id', $userId)->where('role_code', $roleCode)->update(['is_primary' => true]);
                $primary = (object) ['role_code' => $roleCode, 'branch_id' => $branchId];
            }
        }

        DB::table('company_user')->where('company_id', $companyId)->where('user_id', $userId)->update([
            'role_code' => $primary->role_code,
            'branch_id' => $primary->branch_id ?? null,
            'updated_at' => now(),
        ]);
    }
}
