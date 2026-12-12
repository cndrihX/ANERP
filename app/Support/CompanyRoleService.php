<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CompanyRoleService
{
    /**
     * Materialise the built-in role catalogue for a company without replacing
     * any company-edited names, descriptions or permission assignments.
     */
    public static function ensureDefaults(int $companyId): void
    {
        $now = now();
        foreach (CompanyPermissionMap::matrix() as $code => $permissions) {
            DB::table('company_roles')->insertOrIgnore([
                'company_id' => $companyId,
                'role_code' => $code,
                'department_code' => CompanyDepartmentCatalog::departmentForRole($code),
                'name' => self::defaultName($code),
                'description' => self::defaultDescription($code),
                'permissions' => json_encode(array_values($permissions)),
                'is_system' => true,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Backfill department ownership once for existing built-in roles without
        // changing any tenant-specific permission grants.
        foreach (DB::table('company_roles')->where('company_id', $companyId)->get() as $row) {
            $departmentCode = CompanyDepartmentCatalog::departmentForRole((string) $row->role_code);
            if ($departmentCode !== null && empty($row->department_code)) {
                DB::table('company_roles')->where('id', $row->id)->update(['department_code' => $departmentCode, 'updated_at' => $now]);
            }
            $permissions = is_array($row->permissions) ? $row->permissions : (json_decode((string) $row->permissions, true) ?: []);
            if (in_array('*', $permissions, true) || in_array('crud.configured', $permissions, true)) continue;
            $permissions = array_values(array_unique(array_merge($permissions, CompanyModuleCatalog::defaultCrudPermissions($permissions), ['crud.configured'])));
            DB::table('company_roles')->where('id', $row->id)->update(['permissions' => json_encode($permissions), 'updated_at' => $now]);
        }
    }

    /** @return list<array<string, mixed>> */
    public static function definitions(int $companyId): array
    {
        self::ensureDefaults($companyId);

        return DB::table('company_roles')
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('is_system', 'desc')
            ->orderBy('name')
            ->get()
            ->map(static function (object $row): array {
                $permissions = is_array($row->permissions)
                    ? $row->permissions
                    : (json_decode((string) $row->permissions, true) ?: []);

                return [
                    'id' => (int) $row->id,
                    'code' => (string) $row->role_code,
                    'department_code' => (string) ($row->department_code ?? ''),
                    'department_name' => CompanyDepartmentCatalog::label((string) ($row->department_code ?? '')),
                    'name' => (string) $row->name,
                    'description' => (string) ($row->description ?? ''),
                    'permissions' => array_values(array_unique(array_filter($permissions, static fn (string $permission): bool => $permission !== 'crud.configured'))),
                    'is_system' => (bool) $row->is_system,
                    'is_active' => (bool) $row->is_active,
                ];
            })
            ->all();
    }

    /** @return list<string> */
    public static function roleCodes(int $companyId): array
    {
        return array_column(self::definitions($companyId), 'code');
    }

    public static function displayName(string $roleCode, ?int $companyId = null): string
    {
        if ($companyId !== null) {
            $name = DB::table('company_roles')
                ->where('company_id', $companyId)
                ->where('role_code', $roleCode)
                ->where('is_active', true)
                ->value('name');
            if (is_string($name) && $name !== '') return $name;
        }

        return self::defaultName($roleCode);
    }

    /**
     * Return null when no tenant override exists so the static baseline remains
     * compatible with older company records and installations before catalogue
     * initialisation. An array is an authoritative company-specific permission
     * set, including an intentionally empty set.
     *
     * @return list<string>|null
     */
    public static function tenantPermissions(int $companyId, string $roleCode): ?array
    {
        $request = app('request');
        $catalogReadyKey = 'anerp.company-role-catalog-ready.' . $companyId;
        if (!$request->attributes->get($catalogReadyKey, false)) {
            self::ensureDefaults($companyId);
            $request->attributes->set($catalogReadyKey, true);
        }
        $cacheKey = 'anerp.company-role.' . $companyId . '.' . $roleCode;
        if ($request->attributes->has($cacheKey)) {
            return $request->attributes->get($cacheKey);
        }

        $raw = DB::table('company_roles')
            ->where('company_id', $companyId)
            ->where('role_code', $roleCode)
            ->where('is_active', true)
            ->value('permissions');

        if ($raw === null) {
            $request->attributes->set($cacheKey, null);
            return null;
        }

        $permissions = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $permissions = array_values(array_unique(array_filter($permissions, static fn ($permission): bool => is_string($permission) && $permission !== 'crud.configured')));
        $request->attributes->set($cacheKey, $permissions);

        return $permissions;
    }


    /** @return list<string> */
    public static function effectivePermissions(int $companyId, string $roleCode): array
    {
        $tenant = self::tenantPermissions($companyId, $roleCode);
        if ($tenant !== null) {
            return $tenant;
        }

        $baseline = CompanyPermissionMap::matrix()[$roleCode] ?? [];
        if (in_array('*', $baseline, true)) {
            return ['*'];
        }

        return array_values($baseline);
    }

    /**
     * A manager may only assign a role whose entire permission set is a subset
     * of their own. Owners/admins inherit '*' and can delegate every profile.
     */
    public static function canDelegateRole(int $companyId, string $actorRoleCode, string $targetRoleCode): bool
    {
        $actor = self::effectivePermissions($companyId, $actorRoleCode);
        if (in_array('*', $actor, true)) {
            return true;
        }

        $target = self::effectivePermissions($companyId, $targetRoleCode);
        return array_diff($target, $actor) === [];
    }

    public static function defaultName(string $code): string
    {
        $known = [
            'owner' => 'Company Owner',
            'admin' => 'Company Administrator',
            'company_admin' => 'Scoped Company Administrator',
            'it_hod' => 'IT HOD',
            'it_manager' => 'IT Manager',
            'it_staff' => 'IT Staff',
            'audit_hod' => 'Audit HOD',
            'audit_manager' => 'Audit Manager',
            'audit_staff' => 'Audit Staff',
            'finance_hod' => 'Finance HOD',
            'finance_manager_gl' => 'Finance Manager - General Ledger',
            'finance_manager_ap' => 'Finance Manager - Accounts Payable',
            'finance_manager_ar' => 'Finance Manager - Accounts Receivable',
            'finance_manager' => 'Finance Manager',
            'hr_hod' => 'HR HOD',
            'payroll_hod' => 'Payroll HOD',
            'hr_payroll_hod' => 'HR & Payroll HOD',
            'hr_manager' => 'HR Manager',
            'hr_staff' => 'HR Staff',
            'payroll_manager' => 'Payroll Manager',
            'payroll_staff' => 'Payroll Staff',
            'procurement_hod' => 'Procurement HOD',
            'procurement_manager' => 'Procurement Manager',
            'procurement_approver' => 'Procurement Approver',
            'purchasing_staff' => 'Purchasing Staff',
            'marketing_hod' => 'Marketing HOD',
            'marketing_manager' => 'Marketing Manager',
            'marketing_staff' => 'Marketing Staff',
            'merchandising_hod' => 'Marketing HOD / Merchandising HOD',
            'merchandising_manager' => 'Merchandising Manager',
            'merchandising_staff' => 'Merchandising Staff',
            'sales_hod' => 'Sales HOD',
            'sales_rsm' => 'Sales HOD / Regional Sales Manager',
            'retail_hod' => 'Retail HOD',
            'retail_manager' => 'Retail Manager',
            'retail_staff' => 'Retail Staff',
            'sales_manager' => 'Sales Manager',
            'sales_staff' => 'Sales Staff',
            'sales_cashier' => 'Sales Cashier',
            'sales_approver' => 'Sales Approver',
            'logistics_hod' => 'Logistics & Warehouse HOD',
            'logistics_manager' => 'Logistics & Warehouse Manager',
            'logistics_staff' => 'Logistics & Warehouse Staff',
            'warehouse_hod' => 'Warehouse HOD',
            'warehouse_manager' => 'Warehouse Manager',
            'warehouse_staff' => 'Warehouse Staff',
            'dispatch_staff' => 'Dispatch Staff',
            'receiving_staff' => 'Receiving Staff',
            'inventory_manager' => 'Inventory Manager',
            'cost_controller' => 'Cost Controller',
            'accountant' => 'Accountant',
            'employee' => 'Employee',
            'viewer' => 'Viewer',
            'former_employee' => 'Former Employee (Restored / Restricted)',
        ];

        return $known[$code] ?? Str::of($code)->replace('_', ' ')->title()->toString();
    }

    private static function defaultDescription(string $code): string
    {
        return match ($code) {
            'owner' => 'Full company ownership and administration. Keep at least one active owner.',
            'admin' => 'Company-wide administration delegated by a company owner.',
            'company_admin' => 'Company administration with access limited to the registered module, CRUD, approval and system permissions assigned to this role.',
            'it_hod' => 'IT leadership, company account security and authorised system administration.',
            'it_manager' => 'Company-wide IT administration, user and role management, security settings and scoped system audit visibility.',
            'it_staff' => 'Limited IT operational visibility without company role or security administration rights.',
            'marketing_hod' => 'Marketing and merchandising leadership with campaign approval authority.',
            'marketing_manager' => 'Marketing and merchandising campaign operations.',
            'marketing_staff' => 'Marketing and merchandising campaign entry.',
            'retail_hod' => 'Retail operations leadership and authorised sales approvals.',
            'retail_manager' => 'Retail sales, pricing and fulfilment operations.',
            'retail_staff' => 'Retail sales entry and fulfilment.',
            'logistics_hod' => 'Logistics and warehouse leadership, stock control and authorised inventory approvals.',
            'logistics_manager' => 'Logistics, warehouse, receiving and dispatch operations.',
            'logistics_staff' => 'Limited warehouse and logistics receiving operations.',
            'audit_hod' => 'Read-only access to all configured departmental audit investigations.',
            'audit_manager' => 'Read-only access to assigned operational departmental audit investigations.',
            'audit_staff' => 'Read-only access to the limited audit departments granted by the company.',
            'finance_hod' => 'Finance leadership, financial posting, reconciliation and authorised FX and supplier invoice approvals.',
            'hr_hod' => 'Human Resources leadership, employee administration and leave approvals.',
            'payroll_hod' => 'Payroll leadership, payroll processing and payroll approvals.',
            'hr_payroll_hod' => 'Combined HR and payroll leadership role retained for compatibility.',
            'payroll_manager' => 'Payroll preparation and review without final payroll approval.',
            'finance_manager' => 'Finance operations without protected posting or approval authority.',
            'viewer' => 'Read-only access to the modules included in the assigned role.',
            'former_employee' => 'Restricted restored account with no operational ERP permissions until a Company Admin assigns a new role.',
            default => Str::of($code)->replace('_', ' ')->title()->append(' role')->toString(),
        };
    }
}
