<?php

namespace App\Support;

/**
 * Company role matrix for the on-premises ANERP workspace.
 *
 * Approvals and postings deliberately remain role-based. Company administrators
 * can grant additional module access to a named user, but cannot grant the
 * protected approval permissions through a per-user override.
 */
final class CompanyPermissionMap
{
    public static function moduleCatalog(): array
    {
        return CompanyModuleCatalog::all();
    }

    public static function permissionGroups(): array
    {
        return CompanyModuleCatalog::permissionGroups();
    }

    public static function permissionCodes(): array
    {
        $codes = array_values(array_unique(array_merge(self::KNOWN_PERMISSIONS, CompanyModuleCatalog::permissionCodes(), CompanyModuleCatalog::crudPermissionCodes())));
        sort($codes);
        return $codes;
    }

    private const ALL = ['*'];

    private const KNOWN_PERMISSIONS = [
        'inventory.view', 'inventory.manage', 'inventory.barcode.manage', 'inventory.replenishment.manage',
        'inventory.receive', 'inventory.transfer', 'inventory.transfer.route.override', 'inventory.adjust.approve',
        'inventory.transfer.route.override',
        'warehouse.view', 'warehouse.manage', 'warehouse.receive', 'warehouse.dispatch', 'inventory.barcode.manage',
        'procurement.view', 'procurement.create', 'procurement.submit',
        'procurement.receive', 'procurement.approve', 'procurement.invoice.match',
        'procurement.invoice.approve',
        'merchandising.view', 'merchandising.create', 'merchandising.manage', 'merchandising.approve', 'inventory.barcode.manage',
        'finance.view', 'finance.create', 'finance.post', 'finance.reconcile',
        'finance.fx.manage', 'finance.fx.approve',
        'sales.view', 'sales.create', 'sales.approve', 'sales.fulfill', 'sales.pos.view',
        'sales.pricing.manage', 'sales.price.override',
        'hr.view', 'hr.manage', 'hr.leave.submit', 'hr.leave.approve',
        'company.settings.manage',
        'system.backup.run', 'system.database.restore', 'system.database.repair', 'system.cache.clear',
        'system.network.diagnostics', 'system.network.configure', 'system.license.revalidate', 'system.logs.view', 'system.scheduler.view', 'system.users.delete',
        'approval.inbox', 'approval.policies.manage', 'approval.manage.finance', 'approval.manage.hr', 'approval.manage.payroll',
        'approval.manage.sales', 'approval.manage.inventory', 'approval.manage.procurement', 'approval.manage.merchandising',
        'audit.view.finance', 'audit.view.hr', 'audit.view.payroll', 'audit.view.sales', 'audit.view.merchandising',
        'audit.view.inventory', 'audit.view.procurement', 'audit.view.users', 'audit.view.system', 'audit.view.reports',
        'payroll.view', 'payroll.create', 'payroll.approve',
        'reports.view', 'reports.export', 'users.manage', 'roles.manage', 'audit.view',
    ];

    private const PROTECTED_APPROVALS = [
        'inventory.adjust.approve',
        'procurement.approve',
        'procurement.invoice.approve',
        'merchandising.approve',
        'finance.post',
        'finance.fx.approve',
        'sales.approve',
        'sales.price.override',
        'hr.leave.approve',
        'payroll.approve',
        'users.manage',
        'roles.manage',
        'audit.view',
        'company.settings.manage',
        'system.backup.run', 'system.database.restore', 'system.database.repair', 'system.cache.clear',
        'system.network.diagnostics', 'system.network.configure', 'system.license.revalidate', 'system.logs.view', 'system.scheduler.view', 'system.users.delete',
        'approval.policies.manage',
        'approval.manage.finance', 'approval.manage.hr', 'approval.manage.payroll',
        'approval.manage.sales', 'approval.manage.inventory', 'approval.manage.procurement', 'approval.manage.merchandising',
    ];

    private const ROLE_PERMISSIONS = [
        'owner' => self::ALL,
        'admin' => self::ALL,
        'company_admin' => ['users.manage', 'roles.manage', 'company.settings.manage', 'approval.policies.manage', 'system.backup.run', 'system.database.restore', 'system.database.repair', 'system.cache.clear', 'system.network.diagnostics', 'system.network.configure', 'system.license.revalidate', 'system.logs.view', 'system.scheduler.view', 'system.users.delete', 'audit.view.system', 'audit.view.users'],
        'it_manager' => ['company.settings.manage', 'users.manage', 'system.license.revalidate', 'system.network.configure', 'system.network.diagnostics', 'system.logs.view', 'system.scheduler.view', 'audit.view', 'audit.view.system', 'audit.view.users', 'reports.view', 'reports.export'],
        'audit_hod' => ['audit.view.finance', 'audit.view.hr', 'audit.view.payroll', 'audit.view.sales', 'audit.view.inventory', 'audit.view.procurement', 'audit.view.users', 'audit.view.system', 'audit.view.reports', 'audit.view.merchandising', 'reports.view'],
        'audit_manager' => ['audit.view.finance', 'audit.view.hr', 'audit.view.payroll', 'audit.view.inventory', 'audit.view.procurement', 'audit.view.sales', 'audit.view.merchandising', 'reports.view'],
        'audit_staff' => ['audit.view.inventory', 'audit.view.sales', 'audit.view.users'],

        // Finance & Accounting
        'finance_hod' => [
            'approval.inbox', 'approval.manage.finance',
            'finance.view', 'finance.create', 'finance.post', 'finance.reconcile',
            'crud.finance.journals.update',
            'finance.fx.manage', 'finance.fx.approve', 'procurement.view',
            'procurement.invoice.match', 'procurement.invoice.approve',
            'reports.view', 'reports.export',
        ],
        'finance_manager_gl' => ['finance.view', 'finance.create', 'finance.reconcile', 'reports.view', 'reports.export'],
        'finance_manager_ap' => ['finance.view', 'finance.create', 'procurement.view', 'procurement.invoice.match', 'reports.view'],
        'finance_manager_ar' => ['finance.view', 'finance.create', 'sales.view', 'reports.view'],
        'cost_controller' => ['finance.view', 'inventory.view', 'procurement.view', 'sales.view', 'reports.view', 'reports.export'],
        'accountant' => ['finance.view', 'finance.create', 'procurement.view', 'procurement.invoice.match', 'reports.view', 'reports.export'],
        // Legacy finance role remains non-approving; use Finance HOD for posting authority.
        'finance_manager' => ['finance.view', 'finance.create', 'finance.reconcile', 'procurement.view', 'procurement.invoice.match', 'reports.view', 'reports.export'],

        // Human Resources & Payroll
        'hr_hod' => ['approval.inbox', 'approval.manage.hr', 'hr.view', 'hr.manage', 'hr.leave.approve', 'reports.view', 'reports.export'],
        'payroll_hod' => ['approval.inbox', 'approval.manage.payroll', 'hr.view', 'payroll.view', 'payroll.create', 'payroll.approve', 'crud.payroll.runs.update', 'reports.view', 'reports.export'],
        'hr_payroll_hod' => [
            'approval.inbox', 'approval.manage.hr', 'approval.manage.payroll',
            'hr.view', 'hr.manage', 'hr.leave.approve',
            'payroll.view', 'payroll.create', 'payroll.approve', 'crud.payroll.runs.update',
            'reports.view', 'reports.export',
        ],
        'hr_manager' => ['hr.view', 'hr.manage', 'hr.leave.submit', 'reports.view'],
        'hr_staff' => ['hr.people.view'],
        'payroll_manager' => ['hr.view', 'payroll.view', 'payroll.create', 'reports.view'],
        'payroll_staff' => ['payroll.view', 'payroll.create'],
        'employee' => ['hr.leave.submit'],

        // Purchasing & Merchandising
        'procurement_hod' => [
            'approval.inbox', 'approval.manage.procurement',
            'procurement.view', 'procurement.create', 'procurement.submit', 'inventory.barcode.manage', 'procurement.receive',
            'procurement.approve', 'procurement.invoice.match', 'procurement.invoice.approve',
            'inventory.view', 'reports.view',
        ],
        'procurement_manager' => [
            'procurement.view', 'procurement.create', 'procurement.submit', 'procurement.receive',
            'procurement.invoice.match', 'inventory.view', 'reports.view',
        ],
        'procurement_approver' => ['procurement.view', 'procurement.approve', 'procurement.invoice.approve', 'reports.view'],
        'purchasing_staff' => ['procurement.view', 'procurement.create', 'procurement.submit', 'inventory.barcode.manage'],
        'merchandising_hod' => ['approval.inbox', 'approval.manage.merchandising', 'merchandising.view', 'merchandising.create', 'merchandising.manage', 'merchandising.approve', 'inventory.view', 'inventory.barcode.manage', 'reports.view'],
        'merchandising_manager' => ['merchandising.view', 'merchandising.create', 'merchandising.manage', 'inventory.view', 'inventory.barcode.manage', 'reports.view'],
        'merchandising_staff' => ['merchandising.view', 'merchandising.create', 'inventory.barcode.manage'],

        // Retail operations: store leadership, floor operations, stock control and returns.
        'retail_hod' => ['sales.view', 'sales.create', 'sales.approve', 'sales.pricing.manage', 'sales.pos.view', 'inventory.view', 'inventory.manage', 'inventory.barcode.manage', 'merchandising.view', 'merchandising.manage', 'reports.view', 'reports.export'],
        'retail_manager' => ['sales.view', 'sales.create', 'sales.fulfill', 'sales.pricing.manage', 'sales.pos.view', 'inventory.view', 'inventory.manage', 'inventory.barcode.manage', 'merchandising.view', 'merchandising.manage', 'reports.view'],
        'retail_assistant_manager' => ['sales.view', 'sales.create', 'sales.fulfill', 'sales.pos.view', 'inventory.view', 'inventory.manage', 'merchandising.view', 'reports.view'],
        'retail_supervisor' => ['sales.view', 'sales.create', 'sales.fulfill', 'sales.pos.view', 'inventory.view', 'inventory.manage', 'merchandising.view'],
        'retail_staff' => ['sales.view', 'sales.create', 'sales.pos.view', 'inventory.view'],
        'retail_merchandising_staff' => ['merchandising.view', 'merchandising.create', 'inventory.view'],
        'retail_stock_controller' => ['inventory.view', 'inventory.manage', 'inventory.barcode.manage', 'inventory.receive', 'inventory.transfer', 'sales.view', 'reports.view'],
        'retail_returns_officer' => ['sales.view', 'sales.create', 'sales.pos.view'],

        // POS duties are intentionally separated from store management and refund approval.
        'pos_manager' => ['sales.view', 'sales.create', 'sales.pos.view', 'sales.approve', 'sales.pricing.manage', 'reports.view', 'reports.export'],
        'pos_supervisor' => ['sales.view', 'sales.create', 'sales.pos.view', 'reports.view'],
        'pos_senior_cashier' => ['sales.view', 'sales.create', 'sales.pos.view'],
        'pos_cashier' => ['sales.view', 'sales.create', 'sales.pos.view'],
        'pos_auditor' => ['audit.view.sales', 'reports.view'],

        // Sales
        'sales_rsm' => ['approval.inbox', 'approval.manage.sales', 'sales.view', 'sales.approve', 'reports.view', 'reports.export'],
        'sales_manager' => ['sales.view', 'sales.create', 'sales.fulfill', 'sales.pricing.manage', 'inventory.view', 'reports.view'],
        'sales_staff' => ['sales.view', 'sales.create', 'sales.fulfill'],
        'sales_cashier' => ['sales.view', 'sales.create', 'sales.fulfill'],
        'sales_approver' => ['approval.inbox', 'approval.manage.sales', 'sales.view', 'sales.approve', 'reports.view'],

        // Warehouse, dispatch and receiving
        'warehouse_hod' => [
            'approval.inbox', 'approval.manage.inventory',
            'warehouse.view', 'warehouse.manage', 'warehouse.receive', 'warehouse.dispatch',
            'inventory.view', 'inventory.manage', 'inventory.barcode.manage', 'inventory.receive', 'inventory.transfer',
            'inventory.adjust.approve', 'procurement.view', 'procurement.receive',
            'sales.view', 'sales.fulfill', 'reports.view',
        ],
        'warehouse_manager' => [
            'warehouse.view', 'warehouse.manage', 'warehouse.receive', 'warehouse.dispatch',
            'inventory.view', 'inventory.manage', 'inventory.barcode.manage', 'inventory.receive', 'inventory.transfer',
            'procurement.view', 'procurement.receive', 'sales.view', 'sales.fulfill', 'reports.view',
        ],
        'warehouse_staff' => ['warehouse.view', 'inventory.view'],
        'dispatch_staff' => ['warehouse.view', 'warehouse.dispatch', 'inventory.view', 'sales.view', 'sales.fulfill'],
        'receiving_staff' => ['warehouse.view', 'warehouse.receive', 'inventory.view', 'inventory.receive', 'procurement.view', 'procurement.receive'],

        // Legacy inventory and read-only roles
        'inventory_manager' => [
            'inventory.view', 'inventory.manage', 'inventory.barcode.manage', 'inventory.receive', 'inventory.transfer',
            'procurement.view', 'procurement.receive', 'reports.view',
        ],
        'viewer' => ['inventory.view', 'procurement.view', 'reports.view'],
        // Quarantined account restoration profile: permits login recovery and
        // Company Admin reassignment only; it grants no ERP module permissions.
        'former_employee' => [],
    ];

    public static function allows(string $role, string $permission, ?int $companyId = null): bool
    {
        if (!self::isKnownPermission($permission)) {
            return false;
        }

        if ($companyId !== null) {
            $tenantPermissions = CompanyRoleService::tenantPermissions($companyId, $role);
            if ($tenantPermissions !== null) {
                return in_array('*', $tenantPermissions, true)
                    || in_array($permission, $tenantPermissions, true);
            }
        }

        $permissions = self::ROLE_PERMISSIONS[$role] ?? [];

        return in_array('*', $permissions, true)
            || in_array($permission, $permissions, true);
    }

    public static function isKnownPermission(string $permission): bool
    {
        return in_array($permission, self::KNOWN_PERMISSIONS, true)
            || in_array($permission, CompanyModuleCatalog::permissionCodes(), true)
            || in_array($permission, CompanyModuleCatalog::crudPermissionCodes(), true);
    }

    /**
     * Explicit user grants are for additional day-to-day module access only.
     * Approval, posting, security and company-wide control remain role-bound.
     */
    public static function isUserGrantable(string $permission): bool
    {
        return self::isKnownPermission($permission)
            && !in_array($permission, self::PROTECTED_APPROVALS, true)
            && !str_starts_with($permission, 'audit.view.')
            && !str_starts_with($permission, 'crud.audit.');
    }

    /** @return list<string> */
    public static function userGrantablePermissions(): array
    {
        return array_values(array_filter(
            self::KNOWN_PERMISSIONS,
            static fn (string $permission): bool => self::isUserGrantable($permission),
        ));
    }

    /** @return array<string, list<string>> */
    public static function matrix(): array
    {
        return self::ROLE_PERMISSIONS;
    }

    public static function isBuiltInRole(string $role): bool
    {
        return array_key_exists($role, self::ROLE_PERMISSIONS);
    }
}
