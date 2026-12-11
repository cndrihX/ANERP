<?php

namespace App\Http\Controllers;

use App\Support\CompanyAuthorizer;
use App\Support\CompanyModuleCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

final class CompanyHelpController extends Controller
{
    public function index(Request $request): View
    {
        $topics = [
            [
                'section' => 'Getting started',
                'title' => 'Your company workspace',
                'permissions' => [],
                'purpose' => 'ANERP keeps operational records within your licensed customer appliance. Each screen is filtered by your active company membership, role and any operating-branch restriction.',
                'tasks' => [
                    'Confirm the company and operating branch shown for the current session.',
                    'Use the dashboard search to find only the screens available to your role.',
                    'Pin frequently used screens with the star control; pinned shortcuts are personal to your account and company.',
                    'Check Notifications and the Approvals inbox for work awaiting your action.',
                ],
                'hint' => 'Before saving a record, confirm the company, branch, date, currency, document number and source attachment.',
                'approval' => 'Your access role controls which screens and actions are available. Missing access should be referred to a Company Owner, Administrator or IT Manager.',
            ],
            [
                'section' => 'Company administration',
                'title' => 'Users, roles and branch access',
                'permissions' => ['users.manage', 'roles.manage', 'company.settings.manage'],
                'purpose' => 'Company administrators create memberships, assign a company role and set an optional operating-branch restriction. HR job title and department fields are descriptive and never grant a login or application permission.',
                'tasks' => [
                    'Create the account with the employee name and company email address.',
                    'Choose the least-privilege role that matches the employee responsibilities.',
                    'Set the operating branch, or leave the membership company-wide only where the job requires it.',
                    'Review access when a user changes position; resign the company role before offboarding.',
                ],
                'hint' => 'Individual access overrides cannot grant protected approvals, posting, audit, role-management or company-wide system controls.',
                'approval' => 'Only an authorised Company Owner/Administrator can delegate elevated roles. A role manager may assign only permissions included in their own authority.',
            ],
            [
                'section' => 'Inventory',
                'title' => 'Products, warehouses and stock control',
                'permissions' => ['inventory.view', 'warehouse.view', 'inventory.products.view'],
                'purpose' => 'Inventory and Warehousing manages product identifiers, storage locations, stock movement, valuation, replenishment, counts, bins and quarantine.',
                'tasks' => [
                    'Maintain product codes, descriptions, units of measure and barcode aliases before transactions are entered.',
                    'Confirm the warehouse and bin before receiving, putting away, transferring or dispatching goods.',
                    'Review movements and valuation layers after receipts, supplier returns and adjustments.',
                    'Record physical stock counts separately from book balances, then submit variances for independent review.',
                ],
                'hint' => 'Do not use an adjustment to conceal an unrecorded receipt, dispatch or transfer. Record the source transaction and retain the reason/evidence.',
                'approval' => 'Protected stock adjustments and count variances require the assigned Warehouse HOD or authorised stock-control approver.',
            ],
            [
                'section' => 'Procurement',
                'title' => 'Suppliers, purchase orders and receiving',
                'permissions' => ['procurement.view', 'procurement.suppliers.view', 'procurement.orders.view'],
                'purpose' => 'Procurement manages supplier records, purchase orders, goods receipt, supplier invoice matching, import assessments and supplier stock returns.',
                'tasks' => [
                    'Confirm the supplier identity, payment details, tax information and delivery terms.',
                    'Prepare a purchase order with products, units, quantities, prices, delivery branch and supporting quotations.',
                    'Submit the order for approval before committing to the supplier.',
                    'Record actual goods received and document shortages, damage or rejected quantities.',
                    'Match the supplier invoice to the approved order and receipt before posting or payment.',
                ],
                'hint' => 'Never mark goods received until the physical delivery has been checked. Investigate price, quantity, GST and landed-cost differences before invoice approval.',
                'approval' => 'Purchase-order and protected invoice approvals are separate from order preparation and receiving. The preparer must not approve their own transaction.',
            ],
            [
                'section' => 'Finance',
                'title' => 'General ledger, AP/AR and banking',
                'permissions' => ['finance.view', 'finance.overview.view'],
                'purpose' => 'Finance & Accounting brings journals, supplier bills, customer invoices, payments, receipts, statements, credits, banking, FX and GST schedules together.',
                'tasks' => [
                    'Prepare journals, supplier bills and customer invoices with source references and supporting documents.',
                    'Confirm the posting date, branch, PGK/currency, account mapping and tax treatment.',
                    'Review AP/AR allocations, credits, advances and outstanding balances before posting.',
                    'Reconcile bank and EFTPOS settlement records to external statements and reports.',
                    'Use the supported credit note, refund or reversal workflow to correct a posted transaction.',
                ],
                'hint' => 'A dashboard total is not a substitute for the posted ledger or source document. Reconcile control accounts before period close.',
                'approval' => 'Posting, FX approval and protected finance decisions require an independent Finance HOD or explicitly authorised approver.',
            ],
            [
                'section' => 'Sales',
                'title' => 'Sales orders, POS and delivery',
                'permissions' => ['sales.view', 'sales.orders.view', 'sales.pos.view'],
                'purpose' => 'Sales & Point of Sale manages sales orders, customer price lists, POS transactions, returns and delivery execution.',
                'tasks' => [
                    'Confirm the customer, credit status, assigned price list, branch and delivery details.',
                    'Create the sales order with accurate product, quantity, tax and price details.',
                    'Obtain approval for restricted discounts, price overrides or sales exceptions.',
                    'Pick and dispatch the order; retain proof-of-delivery evidence and record failed stops.',
                    'Record and allocate customer receipts or advances, then follow up using statements/reminders.',
                ],
                'hint' => 'Check customer credit and the active price list before confirming the order. A delivery scan or provider callback is not proof of settlement by itself.',
                'approval' => 'Sales approval and price overrides require the RSM or another explicitly authorised approver. Warehouse fulfilment has its own controls.',
            ],
            [
                'section' => 'Human resources',
                'title' => 'Employee records, attendance and leave',
                'permissions' => ['hr.view', 'hr.people.view'],
                'purpose' => 'HR maintains employee master data, linked company logins, attendance and leave records.',
                'tasks' => [
                    'Check the employee, branch, department and effective dates before saving an HR change.',
                    'Link an employee record to the correct active company login where the employee needs system access.',
                    'Record attendance against the correct employee and period.',
                    'Submit leave requests with dates, leave type and supporting evidence; track the decision in Notifications.',
                ],
                'hint' => 'An HR employee record does not automatically create or authorise a login. The company membership and system role remain the access source of truth.',
                'approval' => 'Leave decisions and protected HR actions are handled by the designated HR HOD or authorised manager.',
            ],
            [
                'section' => 'Payroll',
                'title' => 'Payroll runs and payslips',
                'permissions' => ['payroll.view', 'payroll.runs.view'],
                'purpose' => 'Payroll prepares pay runs and payslips from approved employee and pay information, including applicable PNG PAYE and superannuation inputs.',
                'tasks' => [
                    'Choose the correct pay period and review the employee inclusion list.',
                    'Confirm earnings, allowances, deductions, leave, PAYE and superannuation inputs.',
                    'Resolve validation warnings and compare payroll control totals to source records.',
                    'Submit the prepared run for independent approval, then review generated payslips.',
                ],
                'hint' => 'Payroll information is confidential. Do not share payslips or statutory identifiers with users who do not need them.',
                'approval' => 'Payroll preparation and approval are separate duties. The preparer must not approve their own payroll run.',
            ],
            [
                'section' => 'Reports and audit',
                'title' => 'Reports, audit history and investigations',
                'permissions' => ['reports.view', 'reports.overview.view', 'audit.view.finance', 'audit.view.hr', 'audit.view.payroll', 'audit.view.sales', 'audit.view.inventory', 'audit.view.procurement', 'audit.view.users', 'audit.view.system', 'audit.view.reports'],
                'purpose' => 'Reports provide company- and branch-scoped financial and operational views. Audit pages provide read-only evidence for the departments assigned to the user.',
                'tasks' => [
                    'Confirm the company, branch and date range before reviewing a report.',
                    'Use the supporting records for a report to investigate unexpected totals.',
                    'Review the approval and transaction history when investigating an exception.',
                    'Export only the information required for an authorised business purpose.',
                ],
                'hint' => 'Audit write-attempt metadata is not proof that a database transaction committed. A rolled-back query can still appear as an attempt.',
                'approval' => 'Audit access is separately delegated by department and cannot be granted through ordinary individual permission overrides.',
            ],
            [
                'section' => 'Integrations',
                'title' => 'EFTPOS and provider connections',
                'permissions' => ['integrations.eftpos.view', 'company.settings.manage'],
                'purpose' => 'Integration settings hold company EFTPOS connection and adapter configuration. Provider-specific credentials and external callbacks must be validated before production use.',
                'tasks' => [
                    'Confirm the acquirer, processor, terminal model and protocol before configuring a connection.',
                    'Store provider secrets only in the authorised configuration fields.',
                    'Run only the approved sandbox/certification workflow for the selected provider.',
                    'Reconcile settlement reports, fees, reversals and bank deposits.',
                ],
                'hint' => 'A local adapter test or signed webhook fixture does not certify a live acquirer integration.',
                'approval' => 'Company integration settings require the assigned company settings administrator; the acquirer controls its own certification and production enablement.',
            ],
            [
                'section' => 'System operations',
                'title' => 'Appliance settings, backup and restore',
                'permissions' => ['company.settings.manage', 'system.backup.run', 'system.database.restore', 'system.database.repair', 'system.logs.view', 'system.scheduler.view'],
                'purpose' => 'The appliance controls expose company SMTP, network/time configuration, verified database backups, restore, repair, cache, diagnostics, scheduler and logs.',
                'tasks' => [
                    'Check the scheduler heartbeat and logs; confirm the expected backup job succeeded, not merely that the scheduler process is alive.',
                    'Protect uploaded/private files, encrypted archives, deployment configuration and APP_KEY recovery material as well as the database dump.',
                    'Copy verified encrypted backups off the appliance.',
                    'Perform restore drills only against a separate isolated target and record elapsed time and data loss window.',
                ],
                'hint' => 'Never perform a test restore against the live company database. A PostgreSQL dump alone does not protect every uploaded file or server secret.',
                'approval' => 'Backup, restore, repair and system changes require their dedicated system permissions and a company-approved maintenance window.',
            ],
        ];

        $topics = collect($topics)->filter(function (array $topic) use ($request): bool {
            return $topic['permissions'] === []
                || CompanyAuthorizer::hasAnyPermission($request, $topic['permissions']);
        })->values();

        $modules = [];
        foreach (CompanyModuleCatalog::all() as $module) {
            $visibleSubmodules = [];
            foreach ($module['submodules'] as $submodule) {
                $viewPermissions = $submodule['view'] ?? [];
                $canView = $viewPermissions !== [] && collect($viewPermissions)->every(
                    static fn (string $permission): bool => CompanyAuthorizer::hasPermission($request, $permission)
                );
                if (!$canView) {
                    continue;
                }

                $workspaceShortcut = ($submodule['workspace'] ?? true) === true
                    && Route::has($submodule['route']);

                $visibleSubmodules[] = [
                    'key' => $submodule['key'],
                    'name' => $submodule['name'],
                    'workspace' => $workspaceShortcut,
                    'url' => $workspaceShortcut ? route($submodule['route']) : null,
                ];
            }

            if ($visibleSubmodules !== []) {
                $module['visibleSubmodules'] = $visibleSubmodules;
                $modules[] = $module;
            }
        }

        $link = static function (string $routeName, string $label): ?array {
            return Route::has($routeName)
                ? ['label' => $label, 'url' => route($routeName)]
                : null;
        };

        $workflowGuides = [
            [
                'id' => 'purchase-to-pay',
                'title' => 'Purchase to pay',
                'section' => 'Procurement',
                'permissions' => ['procurement.view', 'procurement.orders.view', 'procurement.suppliers.view'],
                'purpose' => 'Create and approve a purchase, receive the actual goods, match the supplier invoice and prepare payment.',
                'steps' => [
                    ['label' => 'Check the supplier record', 'route' => 'procurement.suppliers.index', 'permission' => 'procurement.suppliers.view'],
                    ['label' => 'Create and submit the purchase order', 'route' => 'procurement.orders.index', 'permission' => 'procurement.orders.view'],
                    ['label' => 'Receive goods and record discrepancies', 'route' => 'procurement.orders.index', 'permission' => 'procurement.orders.view'],
                    ['label' => 'Match the supplier invoice', 'route' => 'procurement.matching.index', 'permission' => 'procurement.matching.view'],
                    ['label' => 'Prepare and post supplier payment', 'route' => 'finance.payments.index', 'permission' => 'finance.payments.view'],
                ],
            ],
            [
                'id' => 'order-to-cash',
                'title' => 'Order to cash',
                'section' => 'Sales',
                'permissions' => ['sales.view', 'sales.orders.view', 'sales.pos.view'],
                'purpose' => 'Check customer terms and price, fulfil the order, collect the money and reconcile the receipt.',
                'steps' => [
                    ['label' => 'Review customer price lists', 'route' => 'sales.price-lists.index', 'permission' => 'sales.pricing.view'],
                    ['label' => 'Create and submit sales orders', 'route' => 'sales.orders.index', 'permission' => 'sales.orders.view'],
                    ['label' => 'Run a point-of-sale transaction', 'route' => 'sales.pos.index', 'permission' => 'sales.pos.view'],
                    ['label' => 'Plan delivery and record proof of delivery', 'route' => 'sales.delivery-runs.index', 'permission' => 'sales.delivery.view'],
                    ['label' => 'Record and allocate customer receipts', 'route' => 'finance.receipts.index', 'permission' => 'finance.receipts.view'],
                    ['label' => 'Send statements and reminders', 'route' => 'finance.customer-reminders.index', 'permission' => 'finance.statements.view'],
                ],
            ],
            [
                'id' => 'stock-control',
                'title' => 'Stock control and warehouse movement',
                'section' => 'Inventory',
                'permissions' => ['inventory.view', 'inventory.products.view', 'inventory.movements.view'],
                'purpose' => 'Maintain product and warehouse setup, trace stock movement, count physical stock and resolve controlled variances.',
                'steps' => [
                    ['label' => 'Maintain the product catalogue', 'route' => 'inventory.products.index', 'permission' => 'inventory.products.view'],
                    ['label' => 'Confirm warehouse setup', 'route' => 'inventory.warehouses.index', 'permission' => 'inventory.warehouses.view'],
                    ['label' => 'Review stock movements', 'route' => 'inventory.movements.index', 'permission' => 'inventory.movements.view'],
                    ['label' => 'Create and submit stock counts', 'route' => 'inventory.counts.index', 'permission' => 'inventory.counts.view'],
                    ['label' => 'Reconcile stock transfers', 'route' => 'inventory.transfers.reconciliation', 'permission' => 'inventory.transfers.view'],
                ],
            ],
            [
                'id' => 'people-payroll',
                'title' => 'People and payroll',
                'section' => 'HR and Payroll',
                'permissions' => ['hr.view', 'payroll.view', 'payroll.runs.view'],
                'purpose' => 'Maintain the employee source record, attendance/leave inputs, prepare payroll and obtain independent approval.',
                'steps' => [
                    ['label' => 'Maintain employee records', 'route' => 'hr.index', 'permission' => 'hr.people.view'],
                    ['label' => 'Review attendance', 'route' => 'hr.attendance.index', 'permission' => 'hr.attendance.view'],
                    ['label' => 'Review leave requests', 'route' => 'hr.leave.index', 'permission' => 'hr.leave.view'],
                    ['label' => 'Prepare and review the payroll run', 'route' => 'payroll.index', 'permission' => 'payroll.runs.view'],
                ],
            ],
            [
                'id' => 'finance-close',
                'title' => 'Finance review and period close',
                'section' => 'Finance',
                'permissions' => ['finance.view', 'finance.overview.view'],
                'purpose' => 'Review source postings, reconcile banking and tax control accounts, then produce period reports.',
                'steps' => [
                    ['label' => 'Open the finance workspace', 'route' => 'finance.index', 'permission' => 'finance.overview.view'],
                    ['label' => 'Review bank and EFTPOS reconciliation', 'route' => 'finance.eftpos-reconciliation.index', 'permission' => 'finance.banking.view'],
                    ['label' => 'Review GST summary and returns', 'route' => 'finance.gst-returns.index', 'permission' => 'finance.gst-returns.view'],
                    ['label' => 'Review Section 65A withholding', 'route' => 'finance.section65a.index', 'permission' => 'finance.section-65a.view'],
                    ['label' => 'Generate management reports', 'route' => 'reports.index', 'permission' => 'reports.overview.view'],
                ],
            ],
        ];

        $workflowGuides = collect($workflowGuides)->map(function (array $guide) use ($request, $link): array {
            $guide['steps'] = collect($guide['steps'])
                ->filter(static fn (array $step): bool => CompanyAuthorizer::hasPermission($request, $step['permission']))
                ->map(static fn (array $step): ?array => $link($step['route'], $step['label']))
                ->filter()
                ->values()
                ->all();

            return $guide;
        })->filter(static fn (array $guide): bool => $guide['steps'] !== [])->values();

        return view('help.index', [
            'topics' => $topics,
            'modules' => $modules,
            'workflowGuides' => $workflowGuides,
            'license' => $request->attributes->get('anerpLicense'),
            'company' => $request->attributes->get('activeCompany'),
        ]);
    }
}
