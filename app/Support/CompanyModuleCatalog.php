<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The executable module/submodule catalogue for the OVA.
 *
 * Each entry points to an existing Laravel named route and one or more
 * registered permission codes. A company can tailor role grants and labels,
 * but cannot create an arbitrary URL or bypass route middleware here.
 */
final class CompanyModuleCatalog
{
    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        return [
            [
                'key' => 'company',
                'name' => 'Company Administration',
                'description' => 'Users, memberships, roles and local appliance configuration.',
                'submodules' => [
                    ['key' => 'users', 'name' => 'Users & memberships', 'route' => 'company.users.index', 'view' => ['crud.company.users.read'], 'legacyView' => ['users.manage'], 'permissions' => ['users.manage', 'system.users.delete']],
                    ['key' => 'roles', 'name' => 'Roles & CRUD permissions', 'route' => 'company.roles.index', 'view' => ['crud.company.roles.read'], 'legacyView' => ['roles.manage'], 'permissions' => ['roles.manage']],
                    ['key' => 'system-settings', 'name' => 'System & appliance settings', 'route' => 'company.system-settings.index', 'view' => ['crud.company.system-settings.read'], 'legacyView' => ['company.settings.manage'], 'permissions' => ['company.settings.manage', 'system.backup.run', 'system.database.restore', 'system.database.repair', 'system.cache.clear', 'system.network.diagnostics', 'system.network.configure', 'system.license.revalidate', 'system.logs.view', 'system.scheduler.view']],
                    ['key' => 'approval-policies', 'name' => 'Approval workflows', 'route' => 'company.approval-policies.index', 'view' => ['crud.company.approval-policies.read'], 'legacyView' => ['approval.policies.manage'], 'permissions' => ['approval.policies.manage']],
                ],
            ],
            [
                'key' => 'inventory',
                'name' => 'Inventory & Warehousing',
                'description' => 'Products, stock, warehouse locations and inventory control.',
                'submodules' => [
                    ['key' => 'products', 'name' => 'Products & catalogue', 'route' => 'inventory.products.index', 'view' => ['inventory.products.view'], 'legacyView' => ['inventory.view'], 'permissions' => ['inventory.products.view', 'inventory.view', 'inventory.manage']],
                    ['key' => 'warehouses', 'name' => 'Warehouses', 'route' => 'inventory.warehouses.index', 'view' => ['inventory.warehouses.view'], 'legacyView' => ['warehouse.view', 'inventory.view'], 'permissions' => ['inventory.warehouses.view', 'warehouse.view', 'warehouse.manage']],
                    ['key' => 'movements', 'name' => 'Stock movements', 'route' => 'inventory.movements.index', 'view' => ['inventory.movements.view'], 'legacyView' => ['inventory.view'], 'permissions' => ['inventory.movements.view', 'inventory.view', 'inventory.manage', 'inventory.receive']],
                    ['key' => 'counts', 'name' => 'Stock counts & adjustments', 'route' => 'inventory.counts.index', 'view' => ['inventory.counts.view'], 'legacyView' => ['inventory.view'], 'permissions' => ['inventory.counts.view', 'inventory.view', 'inventory.adjust.approve']],
                    ['key' => 'replenishment', 'name' => 'Replenishment', 'route' => 'inventory.replenishment.index', 'view' => ['inventory.replenishment.view'], 'legacyView' => ['inventory.view'], 'permissions' => ['inventory.replenishment.view', 'inventory.view', 'inventory.replenishment.manage']],
                    ['key' => 'bins', 'name' => 'Warehouse bins & quarantine', 'route' => 'inventory.bins.index', 'view' => ['inventory.bins.view'], 'legacyView' => ['warehouse.view', 'inventory.view'], 'permissions' => ['inventory.bins.view', 'warehouse.view', 'warehouse.manage', 'warehouse.receive', 'warehouse.dispatch', 'inventory.adjust.approve']],
                    ['key' => 'transfers', 'name' => 'Transfer reconciliation', 'route' => 'inventory.transfers.reconciliation', 'view' => ['inventory.transfers.view'], 'legacyView' => ['inventory.view'], 'permissions' => ['inventory.transfers.view', 'inventory.view', 'inventory.transfer']],
                ],
            ],
            [
                'key' => 'procurement',
                'name' => 'Procurement & Suppliers',
                'description' => 'Supplier records, purchasing, receiving and invoice control.',
                'submodules' => [
                    ['key' => 'suppliers', 'name' => 'Suppliers', 'route' => 'procurement.suppliers.index', 'view' => ['procurement.suppliers.view'], 'legacyView' => ['procurement.view'], 'permissions' => ['procurement.suppliers.view', 'procurement.view', 'procurement.create']],
                    ['key' => 'orders', 'name' => 'Purchase orders', 'route' => 'procurement.orders.index', 'view' => ['procurement.orders.view'], 'legacyView' => ['procurement.view'], 'permissions' => ['procurement.orders.view', 'procurement.view', 'procurement.create', 'procurement.submit', 'procurement.receive', 'procurement.approve']],
                    ['key' => 'matching', 'name' => 'Supplier invoice matching', 'route' => 'procurement.matching.index', 'view' => ['procurement.matching.view'], 'legacyView' => ['procurement.view'], 'permissions' => ['procurement.matching.view', 'procurement.view', 'procurement.invoice.match', 'procurement.invoice.approve']],
                    ['key' => 'imports', 'name' => 'Import assessments', 'route' => 'procurement.import-assessments.index', 'view' => ['procurement.imports.view'], 'legacyView' => ['procurement.view'], 'permissions' => ['procurement.imports.view', 'procurement.view', 'procurement.create']],
                    ['key' => 'returns', 'name' => 'Supplier stock returns', 'route' => 'procurement.stock-returns.index', 'view' => ['procurement.returns.view'], 'legacyView' => ['procurement.view'], 'permissions' => ['procurement.returns.view', 'procurement.view', 'procurement.create', 'procurement.receive']],
                ],
            ],
            [
                'key' => 'merchandising',
                'name' => 'Merchandising',
                'description' => 'Campaign planning, product assortments, promotional placement and controlled approvals.',
                'submodules' => [
                    ['key' => 'campaigns', 'name' => 'Campaigns & assortment plans', 'route' => 'merchandising.campaigns.index', 'view' => ['merchandising.view'], 'legacyView' => ['merchandising.view'], 'permissions' => ['merchandising.view', 'merchandising.create', 'merchandising.manage', 'merchandising.approve', 'approval.manage.merchandising']],
                ],
            ],
            [
                'key' => 'finance',
                'name' => 'Finance & Accounting',
                'description' => 'General ledger, accounts payable/receivable, banking and PNG tax workflows.',
                'submodules' => [
                    ['key' => 'overview', 'name' => 'Finance overview', 'route' => 'finance.index', 'view' => ['finance.overview.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.overview.view', 'finance.view', 'finance.create']],
                    ['key' => 'journals', 'name' => 'General ledger journals', 'route' => 'finance.index', 'workspace' => false, 'view' => ['finance.journals.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.journals.view', 'finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'bills', 'name' => 'Supplier bills', 'route' => 'finance.index', 'workspace' => false, 'view' => ['finance.bills.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.bills.view', 'finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'invoices', 'name' => 'Customer invoices', 'route' => 'finance.index', 'workspace' => false, 'view' => ['finance.invoices.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.invoices.view', 'finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'payments', 'name' => 'Supplier payments', 'route' => 'finance.payments.index', 'view' => ['finance.payments.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.payments.view', 'finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'receipts', 'name' => 'Customer receipts', 'route' => 'finance.receipts.index', 'view' => ['finance.receipts.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.receipts.view', 'finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'statements', 'name' => 'Customer statements & reminders', 'route' => 'finance.customer-reminders.index', 'view' => ['finance.statements.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.statements.view', 'finance.view', 'finance.create']],
                    ['key' => 'credit-notes', 'name' => 'Credit, debit notes & refunds', 'route' => 'finance.credit-notes.index', 'view' => ['finance.credit-notes.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.credit-notes.view', 'finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'supplier-credit-notes', 'name' => 'Supplier credit notes', 'route' => 'finance.supplier-credit-notes.index', 'view' => ['finance.supplier-credit-notes.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.supplier-credit-notes.view', 'finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'banking', 'name' => 'Banking & reconciliation', 'route' => 'finance.eftpos-reconciliation.index', 'view' => ['finance.banking.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.banking.view', 'finance.view', 'finance.reconcile']],
                    ['key' => 'fx', 'name' => 'Foreign exchange rates', 'route' => 'finance.fx-rates.index', 'view' => ['finance.fx.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.fx.view', 'finance.view', 'finance.fx.manage', 'finance.fx.approve']],
                    ['key' => 'gst-summary', 'name' => 'GST summary', 'route' => 'finance.gst-summary', 'view' => ['finance.gst-summary.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.gst-summary.view', 'finance.view']],
                    ['key' => 'gst-returns', 'name' => 'GST returns', 'route' => 'finance.gst-returns.index', 'view' => ['finance.gst-returns.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.gst-returns.view', 'finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'gst-withholding', 'name' => 'GST withholding certificates', 'route' => 'finance.gst-withholding.index', 'view' => ['finance.gst-withholding.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.gst-withholding.view', 'finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'section-65a', 'name' => 'Section 65A withholding', 'route' => 'finance.section65a.index', 'view' => ['finance.section-65a.view'], 'legacyView' => ['finance.view'], 'permissions' => ['finance.section-65a.view', 'finance.view', 'finance.create', 'finance.post']],
                ],
            ],
            [
                'key' => 'merchandising',
                'name' => 'Merchandising',
                'description' => 'Product assortment, promotional campaigns, display placement and approval control.',
                'submodules' => [
                    ['key' => 'campaigns', 'name' => 'Campaigns & assortment plans', 'route' => 'merchandising.campaigns.index', 'view' => ['crud.merchandising.campaigns.read'], 'legacyView' => ['merchandising.view'], 'permissions' => ['merchandising.view', 'merchandising.create', 'merchandising.manage', 'merchandising.approve', 'approval.manage.merchandising']],
                ],
            ],
            [
                'key' => 'sales',
                'name' => 'Sales & Point of Sale',
                'description' => 'Sales orders, customer pricing, POS, returns and delivery operations.',
                'submodules' => [
                    ['key' => 'orders', 'name' => 'Sales orders', 'route' => 'sales.orders.index', 'view' => ['sales.orders.view'], 'legacyView' => ['sales.view'], 'permissions' => ['sales.orders.view', 'sales.view', 'sales.create', 'sales.approve', 'sales.fulfill']],
                    ['key' => 'pricing', 'name' => 'Customer price lists', 'route' => 'sales.price-lists.index', 'view' => ['sales.pricing.view'], 'legacyView' => ['sales.view'], 'permissions' => ['sales.pricing.view', 'sales.view', 'sales.pricing.manage', 'sales.price.override']],
                    ['key' => 'pos', 'name' => 'Point of Sale', 'route' => 'sales.pos.index', 'view' => ['sales.pos.view'], 'legacyView' => ['sales.view'], 'permissions' => ['sales.pos.view', 'sales.view', 'sales.create', 'sales.approve']],
                    ['key' => 'returns', 'name' => 'Customer sales returns', 'route' => 'sales.returns.index', 'view' => ['sales.returns.view'], 'legacyView' => ['sales.view'], 'permissions' => ['sales.returns.view', 'sales.view', 'sales.create', 'sales.approve']],
                    ['key' => 'delivery', 'name' => 'Delivery runs', 'route' => 'sales.delivery-runs.index', 'view' => ['sales.delivery.view'], 'legacyView' => ['sales.view'], 'permissions' => ['sales.delivery.view', 'sales.view', 'sales.fulfill']],
                ],
            ],
            [
                'key' => 'hr',
                'name' => 'Human Resources',
                'description' => 'Employees, attendance, leave and people administration.',
                'submodules' => [
                    ['key' => 'people', 'name' => 'Employee records', 'route' => 'hr.index', 'view' => ['hr.people.view'], 'legacyView' => ['hr.view'], 'permissions' => ['hr.people.view', 'hr.view', 'hr.manage']],
                    ['key' => 'leave', 'name' => 'Leave management', 'route' => 'hr.leave.index', 'view' => ['hr.leave.view'], 'legacyView' => ['hr.view'], 'permissions' => ['hr.leave.view', 'hr.view', 'hr.leave.submit', 'hr.leave.approve']],
                    ['key' => 'attendance', 'name' => 'Attendance', 'route' => 'hr.attendance.index', 'view' => ['hr.attendance.view'], 'legacyView' => ['hr.view'], 'permissions' => ['hr.attendance.view', 'hr.view', 'hr.manage']],
                ],
            ],
            [
                'key' => 'payroll',
                'name' => 'Payroll',
                'description' => 'Payroll runs, approvals and employee payslips.',
                'submodules' => [
                    ['key' => 'runs', 'name' => 'Payroll runs', 'route' => 'payroll.index', 'view' => ['payroll.runs.view'], 'legacyView' => ['payroll.view'], 'permissions' => ['payroll.runs.view', 'payroll.view', 'payroll.create', 'payroll.approve']],
                    ['key' => 'payslips', 'name' => 'Payslips', 'route' => 'payroll.index', 'view' => ['payroll.payslips.view'], 'legacyView' => ['payroll.view'], 'permissions' => ['payroll.payslips.view', 'payroll.view']],
                ],
            ],
            [
                'key' => 'reports',
                'name' => 'Reporting & Analytics',
                'description' => 'Management and operational reporting.',
                'submodules' => [
                    ['key' => 'overview', 'name' => 'Reports', 'route' => 'reports.index', 'view' => ['reports.overview.view'], 'legacyView' => ['reports.view'], 'permissions' => ['reports.overview.view', 'reports.view', 'reports.export']],
                ],
            ],
            [
                'key' => 'audit',
                'name' => 'Audit & Investigations',
                'description' => 'Read-only investigation of actions across assigned departments.',
                'submodules' => [
                    ['key' => 'finance', 'name' => 'Finance audit', 'route' => 'audit.finance', 'view' => ['audit.view.finance'], 'permissions' => ['audit.view.finance']],
                    ['key' => 'hr', 'name' => 'Human Resources audit', 'route' => 'audit.hr', 'view' => ['audit.view.hr'], 'permissions' => ['audit.view.hr']],
                    ['key' => 'payroll', 'name' => 'Payroll audit', 'route' => 'audit.payroll', 'view' => ['audit.view.payroll'], 'permissions' => ['audit.view.payroll']],
                    ['key' => 'sales', 'name' => 'Sales & POS audit', 'route' => 'audit.sales', 'view' => ['audit.view.sales'], 'permissions' => ['audit.view.sales']],
                    ['key' => 'inventory', 'name' => 'Inventory & warehouse audit', 'route' => 'audit.inventory', 'view' => ['audit.view.inventory'], 'permissions' => ['audit.view.inventory']],
                    ['key' => 'procurement', 'name' => 'Procurement audit', 'route' => 'audit.procurement', 'view' => ['audit.view.procurement'], 'permissions' => ['audit.view.procurement']],
                    ['key' => 'users', 'name' => 'User & membership audit', 'route' => 'audit.users', 'view' => ['audit.view.users'], 'permissions' => ['audit.view.users']],
                    ['key' => 'system', 'name' => 'System & security audit', 'route' => 'audit.system', 'view' => ['audit.view.system'], 'permissions' => ['audit.view.system']],
                    ['key' => 'reports', 'name' => 'Reporting & export audit', 'route' => 'audit.reports', 'view' => ['audit.view.reports'], 'permissions' => ['audit.view.reports']],
                    ['key' => 'merchandising', 'name' => 'Merchandising audit', 'route' => 'audit.merchandising', 'view' => ['audit.view.merchandising'], 'permissions' => ['audit.view.merchandising']],
                ],
            ],
            [
                'key' => 'integrations',
                'name' => 'Integrations',
                'description' => 'EFTPOS provider and external system connections.',
                'submodules' => [
                    ['key' => 'eftpos', 'name' => 'EFTPOS provider connections', 'route' => 'settings.eftpos-providers.index', 'view' => ['integrations.eftpos.view'], 'legacyView' => ['company.settings.manage'], 'permissions' => ['integrations.eftpos.view', 'company.settings.manage']],
                ],
            ],
        ];
    }

    /** @return list<array{key:string,name:string,description:string,permissions:list<string>}> */
    public static function permissionGroups(): array
    {
        return array_map(static function (array $module): array {
            $permissions = [];
            foreach ($module['submodules'] as $submodule) {
                foreach (array_merge($submodule['view'] ?? [], $submodule['permissions']) as $permission) {
                    $permissions[$permission] = true;
                }
            }

            return [
                'key' => $module['key'],
                'name' => $module['name'],
                'description' => $module['description'],
                'permissions' => array_keys($permissions),
            ];
        }, self::all());
    }

    /** @return list<string> */
    public static function permissionCodes(): array
    {
        $codes = [];
        foreach (self::all() as $module) {
            foreach ($module['submodules'] as $submodule) {
                foreach ($submodule['permissions'] as $permission) {
                    $codes[$permission] = true;
                }
            }
        }

        return array_keys($codes);
    }

    /**
     * Routes whose controllers perform their own tenant lookup and dedicated
     * permission/role checks instead of using the generic CRUD catalogue.
     * Keep this list explicit so protected routes cannot silently go unmapped.
     */
    public static function usesDedicatedControllerGuard(string $routeName): bool
    {
        static $routes = [
            'api.scanner.devices.index',
            'api.scanner.devices.issue',
            'api.scanner.devices.revoke',
            'company.scanner-devices.index',
            'company.organization-architecture.index',
            'company.organization-architecture.save',
            'company.organization-architecture.validate',
            'company.organization-architecture.preview',
            'company.organization-architecture.versions',
            'company.organization-architecture.versions.diff',
            'company.organization-architecture.versions.restore-preview',
            'company.organization-architecture.versions.restore',
            'company.organization-architecture.publish',
            'company.governance.index',
            'company.governance.custom-fields.request',
            'company.governance.custom-fields.decide',
            'company.governance.departments.store',
            'company.governance.departments.update',
            'company.governance.departments.destroy',
            'company.governance.printers.store',
            'company.governance.printers.update',
            'company.governance.printers.destroy',
            'company.governance.sessions.update',
            'company.governance.products.request',
            'company.governance.products.decide',
            'company.governance.employees.deletion.request',
            'company.governance.employees.deletion.decide',
            'exports.bulk',
            'records.attachments.store',
            'records.attachments.download',
            'inventory.products.barcodes.destroy',
        ];

        return in_array($routeName, $routes, true);
    }

    /** Audit departments that can be independently delegated to auditor roles. */
    public static function auditScopes(): array
    {
        return ['finance', 'hr', 'payroll', 'sales', 'inventory', 'procurement', 'users', 'system', 'reports', 'merchandising'];
    }

    /** @return list<string> */
    public static function crudPermissionCodes(): array
    {
        $codes = [];
        foreach (self::all() as $module) {
            foreach ($module['submodules'] as $submodule) {
                $actions = $module['key'] === 'audit' ? ['read'] : ['read', 'create', 'update', 'delete'];
                foreach ($actions as $action) {
                    $codes[] = 'crud.' . $module['key'] . '.' . $submodule['key'] . '.' . $action;
                }
            }
        }
        return $codes;
    }

    /** Map a legacy role's module grants to conservative CRUD defaults; deletion is never defaulted. */
    public static function defaultCrudPermissions(array $permissions): array
    {
        if (in_array('*', $permissions, true)) return [];
        $grants = [];
        foreach (self::all() as $module) {
            foreach ($module['submodules'] as $submodule) {
                $legacy = array_values(array_unique(array_merge($submodule['view'], $submodule['permissions'])));
                $legacyView = $submodule['legacyView'] ?? [];
                // Legacy view aliases are alternatives, not cumulative requirements:
                // e.g. inventory.view grants warehouse read just as warehouse.view does.
                $hasView = array_diff($submodule['view'], $permissions) === []
                    || ($legacyView !== [] && array_intersect($legacyView, $permissions) !== []);
                if ($hasView) {
                    foreach ($submodule['view'] as $viewPermission) $grants[] = $viewPermission;
                    $grants[] = 'crud.' . $module['key'] . '.' . $submodule['key'] . '.read';
                }
                if ($module['key'] === 'audit') continue;
                $createCodes = array_values(array_filter($legacy, static fn (string $p): bool =>
                    str_ends_with($p, '.create') || str_ends_with($p, '.submit') ||
                    (str_ends_with($p, '.manage') && $p !== 'company.settings.manage')
                ));
                if (count(array_intersect($createCodes, $permissions)) > 0 || ($module['key'] === 'integrations' && in_array('company.settings.manage', $permissions, true))) {
                    $grants[] = 'crud.' . $module['key'] . '.' . $submodule['key'] . '.create';
                }
                $updateCodes = array_values(array_filter($legacy, static fn (string $p): bool =>
                    str_ends_with($p, '.manage') || str_ends_with($p, '.approve') ||
                    str_ends_with($p, '.post') || str_ends_with($p, '.reconcile') ||
                    str_ends_with($p, '.receive') || str_ends_with($p, '.dispatch') ||
                    str_ends_with($p, '.fulfill') || str_ends_with($p, '.transfer') ||
                    str_ends_with($p, '.override')
                ));
                if (count(array_intersect($updateCodes, $permissions)) > 0) {
                    $grants[] = 'crud.' . $module['key'] . '.' . $submodule['key'] . '.update';
                }
            }
        }
        return array_values(array_unique($grants));
    }

    /** @return array{module:string,submodule:string}|null */
    public static function moduleScopeForPath(string $path): ?array
    {
        $map = [
            '/audit/merchandising' => ['audit','merchandising'], '/audit/finance' => ['audit','finance'], '/audit/hr' => ['audit','hr'],
            '/audit/payroll' => ['audit','payroll'], '/audit/sales' => ['audit','sales'],
            '/audit/inventory' => ['audit','inventory'], '/audit/procurement' => ['audit','procurement'],
            '/audit/users' => ['audit','users'], '/audit/system' => ['audit','system'],
            '/audit/reports' => ['audit','reports'],
            '/company/system-settings' => ['company','system-settings'],
            '/company/approval-policies' => ['company','approval-policies'],
            '/company/system-operations' => ['company','system-settings'],
            '/company/roles' => ['company','roles'], '/company/users' => ['company','users'],
            '/company/invitations' => ['company','users'],
            '/inventory/products' => ['inventory','products'], '/inventory/warehouses' => ['inventory','warehouses'],
            '/inventory/costing' => ['inventory','movements'],
            '/inventory/replenishment' => ['inventory','replenishment'], '/inventory/bins' => ['inventory','bins'],
            '/inventory/counts' => ['inventory','counts'], '/inventory/movements' => ['inventory','movements'],
            '/inventory/transfers' => ['inventory','transfers'],
            '/procurement/suppliers' => ['procurement','suppliers'], '/procurement/orders' => ['procurement','orders'],
            '/procurement/matching' => ['procurement','matching'], '/procurement/import-assessments' => ['procurement','imports'],
            '/procurement/stock-returns' => ['procurement','returns'],
            '/finance/journals' => ['finance','journals'], '/finance/bills' => ['finance','bills'],
            '/finance/invoices' => ['finance','invoices'],
            '/finance/customer-reminders' => ['finance','statements'], '/finance/customers' => ['finance','statements'],
            '/finance/supplier-credit-notes' => ['finance','supplier-credit-notes'],
            '/finance/eftpos-reconciliation' => ['finance','banking'], '/finance/bank-accounts' => ['finance','banking'],
            '/finance/bank-transactions' => ['finance','banking'], '/finance/fx-rates' => ['finance','fx'],
            '/finance/gst-summary' => ['finance','gst-summary'], '/finance/tax-settings' => ['finance','gst-summary'],
            '/finance/gst-returns' => ['finance','gst-returns'],
            '/finance/gst-withholding-certificates' => ['finance','gst-withholding'],
            '/finance/section-65a' => ['finance','section-65a'], '/finance/payments' => ['finance','payments'],
            '/finance/receipts' => ['finance','receipts'], '/finance/credit-notes' => ['finance','credit-notes'],
            '/finance/debit-notes' => ['finance','credit-notes'], '/finance/refunds' => ['finance','credit-notes'],
            '/finance' => ['finance','overview'],
            '/merchandising/campaigns' => ['merchandising','campaigns'],
            '/sales/orders' => ['sales','orders'], '/sales/price-lists' => ['sales','pricing'],
            '/sales/pos' => ['sales','pos'], '/sales/returns' => ['sales','returns'],
            '/sales/delivery-runs' => ['sales','delivery'], '/sales/dispatches' => ['sales','delivery'],
            '/sales/dispatch-variances' => ['sales','delivery'],
            '/hr/leave-types' => ['hr','leave'], '/hr/leave' => ['hr','leave'],
            '/hr/super-participation' => ['company','system-settings'],
            '/hr/attendance' => ['hr','attendance'], '/hr' => ['hr','people'],
            '/payroll/payslips' => ['payroll','payslips'], '/payroll' => ['payroll','runs'],
            '/reports' => ['reports','overview'], '/settings/eftpos-providers' => ['integrations','eftpos'],
            '/security' => ['audit','system'],
        ];
        uksort($map, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        foreach ($map as $prefix => [$module, $submodule]) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return ['module' => $module, 'submodule' => $submodule];
            }
        }
        return null;
    }


    /** Each executable submodule has an independent Read grant. */
    public static function viewPermissionsForRequest(Request $request): array
    {
        if (!in_array(strtoupper($request->method()), ['GET', 'HEAD'], true)) return [];
        $scope = self::moduleScopeForPath('/' . ltrim($request->path(), '/'));
        if (!$scope) return [];
        foreach (self::all() as $module) {
            if ($module['key'] !== $scope['module']) continue;
            foreach ($module['submodules'] as $submodule) {
                if ($submodule['key'] === $scope['submodule']) return $submodule['view'] ?? [];
            }
        }
        return [];
    }

    /** Resolve department audit scope independently of the CRUD route mapping. */
    public static function auditModuleForPath(string $path): array
    {
        if (str_starts_with($path, '/approvals')) {
            return ['module' => 'system', 'submodule' => 'approvals'];
        }
        if (str_starts_with($path, '/audit') || $path === '/company/audit') {
            return ['module' => 'system', 'submodule' => 'audit-access'];
        }
        if (str_starts_with($path, '/security')) {
            return ['module' => 'system', 'submodule' => 'security'];
        }

        $scope = self::moduleScopeForPath($path);
        if (!$scope) return ['module' => 'system', 'submodule' => 'unmapped'];
        if ($scope['module'] === 'company') {
            return [
                'module' => $scope['submodule'] === 'system-settings' ? 'system' : 'users',
                'submodule' => $scope['submodule'],
            ];
        }
        return $scope;
    }

    public static function actionForRequest(Request $request): string
    {
        $method = strtoupper($request->method());
        if (in_array($method, ['GET', 'HEAD'], true)) return 'read';
        $path = '/' . ltrim($request->path(), '/');
        if ($method === 'DELETE') return 'delete';
        if (in_array($method, ['PUT', 'PATCH'], true)) return 'update';
        if ($method === 'POST') {
            if (preg_match('~^/merchandising/campaigns/[0-9]+/submit$~', $path)) return 'create';
            // This company-wide policy endpoint is a POST but changes an existing valuation setting.
            if ($path === '/inventory/costing') return 'update';
            if (str_starts_with($path, '/company/system-settings')) return 'update';
            if (str_starts_with($path, '/company/approval-policies')) return 'update';
            if (str_starts_with($path, '/company/system-operations/backup')) return 'create';
            if (preg_match('~^/company/system-operations/(restore|repair|clear-cache|license/revalidate)$~', $path)) return 'update';
            if (str_starts_with($path, '/company/system-operations/ping')) return 'read';
            if (preg_match('~/(approve|post|submit|receive|dispatch|fulfil|fulfill|close|cancel|reverse|verify|activate|revoke|resign-role|decision|assign|run|putaway|scan|pod|arrive|fail|match|reconcile|rotate-endpoint|certify|test-smtp|revalidate)(/|$)~i', $path)) return 'update';
            return 'create';
        }
        return 'read';
    }

    public static function crudPermissionForRequest(Request $request): ?string
    {
        $scope = self::moduleScopeForPath('/' . ltrim($request->path(), '/'));
        if (!$scope) return null;
        $action = self::actionForRequest($request);
        if ($scope['module'] === 'audit') $action = 'read';
        return 'crud.' . $scope['module'] . '.' . $scope['submodule'] . '.' . $action;
    }

}
