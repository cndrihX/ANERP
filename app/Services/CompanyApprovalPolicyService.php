<?php

namespace App\Services;

use App\Support\CompanyModuleCatalog;
use Illuminate\Support\Facades\DB;

final class CompanyApprovalPolicyService
{
    private const DEPARTMENT_APPROVERS = [
        'finance' => ['finance_hod'],
        'hr' => ['hr_hod'],
        'payroll' => ['payroll_hod'],
        'sales' => ['sales_approver', 'sales_rsm'],
        'inventory' => ['warehouse_hod'],
        'procurement' => ['procurement_hod'],
    ];

    public function ensureDefaults(int $companyId): void
    {
        $now = now();
        foreach (CompanyModuleCatalog::all() as $module) {
            if (!array_key_exists($module['key'], self::DEPARTMENT_APPROVERS)) continue;
            $approverRoles = self::DEPARTMENT_APPROVERS[$module['key']];
            $directRoles = array_values(array_unique(array_merge(['owner', 'admin'], $approverRoles)));
            foreach ($module['submodules'] as $submodule) {
                foreach (['create', 'update', 'delete'] as $action) {
                    DB::table('company_approval_policies')->insertOrIgnore([
                        'company_id' => $companyId,
                        'module_key' => $module['key'],
                        'submodule_key' => $submodule['key'],
                        'action_key' => $action,
                        'approval_required' => true,
                        'approver_role_codes' => json_encode($approverRoles),
                        'direct_role_codes' => json_encode($directRoles),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function policyFor(int $companyId, string $module, string $submodule, string $action): ?array
    {
        $this->ensureDefaults($companyId);
        $row = DB::table('company_approval_policies')
            ->where('company_id', $companyId)
            ->where('module_key', $module)
            ->where('submodule_key', $submodule)
            ->where('action_key', $action)
            ->first();

        if (!$row) return null;
        $decode = static fn ($value): array => is_array($value) ? $value : (json_decode((string) $value, true) ?: []);
        return [
            'approval_required' => (bool) $row->approval_required,
            'approver_role_codes' => array_values(array_filter($decode($row->approver_role_codes), 'is_string')),
            'direct_role_codes' => array_values(array_filter($decode($row->direct_role_codes), 'is_string')),
        ];
    }

    public function shouldQueue(int $companyId, string $actorRole, string $module, string $submodule, string $action): bool
    {
        if (!in_array($action, ['create', 'update', 'delete'], true)) return false;
        $policy = $this->policyFor($companyId, $module, $submodule, $action);
        if (!$policy || !$policy['approval_required']) return false;
        if (in_array($actorRole, $policy['direct_role_codes'], true)) return false;
        return true;
    }

    public function approverRoles(int $companyId, string $module, string $submodule, string $action): array
    {
        return $this->policyFor($companyId, $module, $submodule, $action)['approver_role_codes'] ?? [];
    }
}
