<?php

namespace App\Support;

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
                'description' => 'Users, roles, branches and company audit.',
                'submodules' => [
                    ['key' => 'users', 'name' => 'Users & memberships', 'route' => 'company.users.index', 'view' => ['users.manage', 'roles.manage'], 'permissions' => ['users.manage', 'roles.manage']],
                    ['key' => 'audit', 'name' => 'Audit history', 'route' => 'company.audit', 'view' => ['users.manage', 'roles.manage', 'audit.view'], 'permissions' => ['users.manage', 'roles.manage', 'audit.view']],
                ],
            ],
            [
                'key' => 'inventory',
                'name' => 'Inventory & Warehousing',
                'description' => 'Products, stock, warehouse locations and inventory control.',
                'submodules' => [
                    ['key' => 'products', 'name' => 'Products & catalogue', 'route' => 'inventory.products.index', 'view' => ['inventory.view'], 'permissions' => ['inventory.view', 'inventory.manage']],
                    ['key' => 'warehouses', 'name' => 'Warehouses', 'route' => 'inventory.warehouses.index', 'view' => ['warehouse.view'], 'permissions' => ['warehouse.view', 'warehouse.manage']],
                    ['key' => 'movements', 'name' => 'Stock movements', 'route' => 'inventory.movements.index', 'view' => ['inventory.view'], 'permissions' => ['inventory.view', 'inventory.manage', 'inventory.receive']],
                    ['key' => 'counts', 'name' => 'Stock counts & adjustments', 'route' => 'inventory.counts.index', 'view' => ['inventory.view'], 'permissions' => ['inventory.view', 'inventory.adjust.approve']],
                    ['key' => 'replenishment', 'name' => 'Replenishment', 'route' => 'inventory.replenishment.index', 'view' => ['inventory.view'], 'permissions' => ['inventory.view', 'inventory.replenishment.manage']],
                    ['key' => 'bins', 'name' => 'Warehouse bins & quarantine', 'route' => 'inventory.bins.index', 'view' => ['warehouse.view'], 'permissions' => ['warehouse.view', 'warehouse.manage', 'warehouse.receive', 'warehouse.dispatch', 'inventory.adjust.approve']],
                    ['key' => 'transfers', 'name' => 'Transfer reconciliation', 'route' => 'inventory.transfers.reconciliation', 'view' => ['inventory.view'], 'permissions' => ['inventory.view', 'inventory.transfer']],
                ],
            ],
            [
                'key' => 'procurement',
                'name' => 'Procurement & Suppliers',
                'description' => 'Supplier records, purchasing, receiving and invoice control.',
                'submodules' => [
                    ['key' => 'suppliers', 'name' => 'Suppliers', 'route' => 'procurement.suppliers.index', 'view' => ['procurement.view'], 'permissions' => ['procurement.view', 'procurement.create']],
                    ['key' => 'orders', 'name' => 'Purchase orders', 'route' => 'procurement.orders.index', 'view' => ['procurement.view'], 'permissions' => ['procurement.view', 'procurement.create', 'procurement.submit', 'procurement.receive', 'procurement.approve']],
                    ['key' => 'matching', 'name' => 'Supplier invoice matching', 'route' => 'procurement.matching.index', 'view' => ['procurement.view'], 'permissions' => ['procurement.view', 'procurement.invoice.match', 'procurement.invoice.approve']],
                    ['key' => 'imports', 'name' => 'Import assessments', 'route' => 'procurement.import-assessments.index', 'view' => ['procurement.view'], 'permissions' => ['procurement.view', 'procurement.create']],
                    ['key' => 'returns', 'name' => 'Supplier stock returns', 'route' => 'procurement.stock-returns.index', 'view' => ['procurement.view'], 'permissions' => ['procurement.view', 'procurement.create', 'procurement.receive']],
                ],
            ],
            [
                'key' => 'finance',
                'name' => 'Finance & Accounting',
                'description' => 'General ledger, accounts payable/receivable, banking and PNG tax workflows.',
                'submodules' => [
                    ['key' => 'overview', 'name' => 'Finance overview', 'route' => 'finance.index', 'view' => ['finance.view'], 'permissions' => ['finance.view', 'finance.create']],
                    ['key' => 'payments', 'name' => 'Supplier payments', 'route' => 'finance.payments.index', 'view' => ['finance.view'], 'permissions' => ['finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'receipts', 'name' => 'Customer receipts', 'route' => 'finance.receipts.index', 'view' => ['finance.view'], 'permissions' => ['finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'statements', 'name' => 'Customer statements & reminders', 'route' => 'finance.customer-reminders.index', 'view' => ['finance.view'], 'permissions' => ['finance.view', 'finance.create']],
                    ['key' => 'credit-notes', 'name' => 'Credit, debit notes & refunds', 'route' => 'finance.credit-notes.index', 'view' => ['finance.view'], 'permissions' => ['finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'supplier-credit-notes', 'name' => 'Supplier credit notes', 'route' => 'finance.supplier-credit-notes.index', 'view' => ['finance.view'], 'permissions' => ['finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'banking', 'name' => 'Banking & reconciliation', 'route' => 'finance.eftpos-reconciliation.index', 'view' => ['finance.view'], 'permissions' => ['finance.view', 'finance.reconcile']],
                    ['key' => 'fx', 'name' => 'Foreign exchange rates', 'route' => 'finance.fx-rates.index', 'view' => ['finance.view'], 'permissions' => ['finance.view', 'finance.fx.manage', 'finance.fx.approve']],
                    ['key' => 'gst-summary', 'name' => 'GST summary', 'route' => 'finance.gst-summary', 'view' => ['finance.view'], 'permissions' => ['finance.view']],
                    ['key' => 'gst-returns', 'name' => 'GST returns', 'route' => 'finance.gst-returns.index', 'view' => ['finance.view'], 'permissions' => ['finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'gst-withholding', 'name' => 'GST withholding certificates', 'route' => 'finance.gst-withholding.index', 'view' => ['finance.view'], 'permissions' => ['finance.view', 'finance.create', 'finance.post']],
                    ['key' => 'section-65a', 'name' => 'Section 65A withholding', 'route' => 'finance.section65a.index', 'view' => ['finance.view'], 'permissions' => ['finance.view', 'finance.create', 'finance.post']],
                ],
            ],
            [
                'key' => 'sales',
                'name' => 'Sales & Point of Sale',
                'description' => 'Sales orders, customer pricing, POS, returns and delivery operations.',
                'submodules' => [
                    ['key' => 'orders', 'name' => 'Sales orders', 'route' => 'sales.orders.index', 'view' => ['sales.view'], 'permissions' => ['sales.view', 'sales.create', 'sales.approve', 'sales.fulfill']],
                    ['key' => 'pricing', 'name' => 'Customer price lists', 'route' => 'sales.price-lists.index', 'view' => ['sales.view'], 'permissions' => ['sales.view', 'sales.pricing.manage', 'sales.price.override']],
                    ['key' => 'pos', 'name' => 'Point of Sale', 'route' => 'sales.pos.index', 'view' => ['sales.view'], 'permissions' => ['sales.view', 'sales.create', 'sales.approve']],
                    ['key' => 'returns', 'name' => 'Customer sales returns', 'route' => 'sales.returns.index', 'view' => ['sales.view'], 'permissions' => ['sales.view', 'sales.create', 'sales.approve']],
                    ['key' => 'delivery', 'name' => 'Delivery runs', 'route' => 'sales.delivery-runs.index', 'view' => ['sales.view'], 'permissions' => ['sales.view', 'sales.fulfill']],
                ],
            ],
            [
                'key' => 'hr',
                'name' => 'Human Resources',
                'description' => 'Employees, attendance, leave and people administration.',
                'submodules' => [
                    ['key' => 'people', 'name' => 'Employee records', 'route' => 'hr.index', 'view' => ['hr.view'], 'permissions' => ['hr.view', 'hr.manage']],
                    ['key' => 'leave', 'name' => 'Leave management', 'route' => 'hr.index', 'view' => ['hr.view'], 'permissions' => ['hr.view', 'hr.leave.submit', 'hr.leave.approve']],
                    ['key' => 'attendance', 'name' => 'Attendance', 'route' => 'hr.index', 'view' => ['hr.view'], 'permissions' => ['hr.view', 'hr.manage']],
                ],
            ],
            [
                'key' => 'payroll',
                'name' => 'Payroll',
                'description' => 'Payroll runs, approvals and employee payslips.',
                'submodules' => [
                    ['key' => 'runs', 'name' => 'Payroll runs', 'route' => 'payroll.index', 'view' => ['payroll.view'], 'permissions' => ['payroll.view', 'payroll.create', 'payroll.approve']],
                    ['key' => 'payslips', 'name' => 'Payslips', 'route' => 'payroll.index', 'view' => ['payroll.view'], 'permissions' => ['payroll.view']],
                ],
            ],
            [
                'key' => 'reports',
                'name' => 'Reporting & Analytics',
                'description' => 'Management and operational reporting.',
                'submodules' => [
                    ['key' => 'overview', 'name' => 'Reports', 'route' => 'reports.index', 'view' => ['reports.view'], 'permissions' => ['reports.view', 'reports.export']],
                ],
            ],
            [
                'key' => 'integrations',
                'name' => 'Integrations',
                'description' => 'EFTPOS provider and external system connections.',
                'submodules' => [
                    ['key' => 'eftpos', 'name' => 'EFTPOS provider connections', 'route' => 'settings.eftpos-providers.index', 'view' => ['company.settings.manage'], 'permissions' => ['company.settings.manage']],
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
                foreach ($submodule['permissions'] as $permission) {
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
}
