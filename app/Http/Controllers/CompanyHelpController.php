<?php

namespace App\Http\Controllers;

use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CompanyHelpController extends Controller
{
    public function index(Request $request): View
    {
        $topics = [
            [
                'title' => 'Company Administration & IT',
                'section' => 'Administration',
                'permissions' => ['users.manage', 'roles.manage', 'company.settings.manage'],
                'purpose' => 'Company IT administrators maintain employee accounts, branch assignments and module access. Grant only the modules employees need for their assigned position.',
                'tasks' => [
                    'Invite an employee using their company email and assign the correct department role.',
                    'Assign the employee to the branch where they work.',
                    'Grant additional day-to-day module access only where required by the job.',
                    'Review access when an employee changes position or leaves the company.',
                ],
                'hint' => 'Never grant approval, posting, audit or company-wide control rights as an individual override. Assign those through the appropriate HOD or company administrator role.',
                'approval' => 'Company owner/admin authority is required to change company users, roles and settings.',
            ],
            [
                'title' => 'Finance & Accounting',
                'section' => 'Finance',
                'permissions' => ['finance.view', 'finance.create', 'finance.post', 'finance.reconcile'],
                'purpose' => 'Finance brings general ledger, accounts payable, accounts receivable, cash and banking, statutory reporting and cost-control work together.',
                'tasks' => [
                    'Finance Manager GL: prepare journals and supporting schedules for HOD review.',
                    'Finance Manager AP: manage supplier bills, matching and payment preparation.',
                    'Finance Manager AR: manage customer invoices, receipts and receivable follow-up.',
                    'Accountants: prepare reconciliations and routine supporting entries.',
                    'Cost Controller: review cost movements, budgets and margin information.',
                    'Finance HOD: review and approve protected postings and finance control decisions.',
                ],
                'hint' => 'Attach source documents, confirm company and branch context, and use maker-checker approval. Do not post an entry that you prepared yourself when the workflow requires independent review.',
                'approval' => 'Posting and finance FX approval are reserved for Finance HOD or another explicitly authorised approval role. GL/AP/AR managers and accountants prepare work for approval.',
            ],
            [
                'title' => 'Human Resources (HR)',
                'section' => 'HR',
                'permissions' => ['hr.view', 'hr.manage', 'hr.leave.submit', 'hr.leave.approve'],
                'purpose' => 'HR maintains employee master data, employment records, department and branch assignments, leave and attendance.',
                'tasks' => [
                    'HR Managers maintain approved employee details and routine HR records.',
                    'HR Staff maintain records and prepare leave or attendance updates within their access.',
                    'Employees submit their own leave requests and review their own permitted information.',
                    'HR & Payroll HOD reviews sensitive HR changes and leave approvals.',
                ],
                'hint' => 'Use the employee record as the source of truth. Check the employee, branch and effective date before saving a change.',
                'approval' => 'Leave decisions and protected HR actions require the designated HR & Payroll HOD or approved manager.',
            ],
            [
                'title' => 'Payroll',
                'section' => 'Payroll',
                'permissions' => ['payroll.view', 'payroll.create', 'payroll.approve'],
                'purpose' => 'Payroll prepares pay runs and payslips from approved employee and pay information, including applicable PNG PAYE and superannuation calculations.',
                'tasks' => [
                    'Payroll Staff prepare pay data and review draft calculations.',
                    'Payroll Managers prepare a payroll run and resolve validation warnings.',
                    'HR & Payroll HOD reviews the control totals and approves the run.',
                    'Keep payroll documents and employee pay information confidential.',
                ],
                'hint' => 'Review the pay period, employee inclusion, allowances, deductions and statutory values before submitting the run.',
                'approval' => 'Payroll approval is separate from payroll preparation. The preparer must not approve their own run.',
            ],
            [
                'title' => 'Purchasing & Procurement',
                'section' => 'Procurement',
                'permissions' => ['procurement.view', 'procurement.create', 'procurement.submit', 'procurement.approve', 'procurement.receive'],
                'purpose' => 'Procurement manages suppliers, purchase requisitions, purchase orders, goods receiving and invoice matching.',
                'tasks' => [
                    'Purchasing Staff prepare requisitions and purchase orders with supporting quotations.',
                    'Procurement Managers review quantities, supplier details, delivery requirements and supporting documents.',
                    'Receiving staff record actual goods received and discrepancies.',
                    'Procurement HOD approves orders and designated supplier invoice decisions.',
                ],
                'hint' => 'Do not mark goods as received until quantities and condition have been checked against the delivery. Record shortages or damage as discrepancies.',
                'approval' => 'Purchase order approval and protected invoice approval require Procurement HOD or a specifically authorised approver.',
            ],
            [
                'title' => 'Merchandising',
                'section' => 'Merchandising',
                'permissions' => ['merchandising.view', 'merchandising.create', 'merchandising.manage', 'merchandising.approve'],
                'purpose' => 'Merchandising manages product ranges, assortment, pricing preparation and product lifecycle information.',
                'tasks' => [
                    'Merchandising Staff maintain product data and propose assortment updates.',
                    'Merchandising Managers review category and product changes.',
                    'Merchandising HOD approves protected assortment or commercial decisions.',
                ],
                'hint' => 'Check product code, pack size, unit of measure, tax treatment and effective dates before publishing changes.',
                'approval' => 'Protected merchandising changes require HOD approval.',
            ],
            [
                'title' => 'Sales',
                'section' => 'Sales',
                'permissions' => ['sales.view', 'sales.create', 'sales.approve', 'sales.fulfill'],
                'purpose' => 'Sales manages customers, orders, pricing, dispatch fulfilment and sales reporting.',
                'tasks' => [
                    'Sales Staff create and follow up customer orders.',
                    'Sales Managers manage the sales pipeline, approved pricing and fulfilment coordination.',
                    'RSM reviews regional sales performance and protected sales approvals.',
                    'Warehouse teams complete the physical dispatch and proof of delivery.',
                ],
                'hint' => 'Check customer, price list, credit status, tax and delivery branch before confirming an order.',
                'approval' => 'Sales approvals and price overrides remain restricted to the RSM or an explicitly authorised approver.',
            ],
            [
                'title' => 'Warehouse & Logistics',
                'section' => 'Warehouse',
                'permissions' => ['warehouse.view', 'warehouse.manage', 'warehouse.receive', 'warehouse.dispatch', 'inventory.receive', 'inventory.transfer'],
                'purpose' => 'Warehouse and Logistics coordinate receiving, put-away, picking, dispatch, stock transfers and stock custody.',
                'tasks' => [
                    'Receiving Staff confirm supplier deliveries and record actual quantities.',
                    'Dispatch Staff pick and dispatch authorised sales orders.',
                    'Warehouse Managers supervise stock handling, bins, transfers and discrepancy resolution.',
                    'Warehouse HOD oversees warehouse controls and approves protected adjustments.',
                ],
                'hint' => 'Scan or confirm the correct product, lot/bin and quantity. A physical stock count should be recorded independently from the adjustment approval.',
                'approval' => 'Protected stock adjustments require Warehouse HOD or an approved stock-control authority.',
            ],
            [
                'title' => 'Reporting & Audit',
                'section' => 'Reporting',
                'permissions' => ['reports.view', 'reports.export', 'audit.view'],
                'purpose' => 'Reports provide company-scoped operational and financial views. Audit records show who performed important actions and when.',
                'tasks' => [
                    'Use the correct company, branch and reporting period before interpreting results.',
                    'Export only the information needed for an authorised business purpose.',
                    'Review source documents and approval history when an exception appears.',
                ],
                'hint' => 'A dashboard summary is not a substitute for an approved ledger or source document. Check filters before sharing a report.',
                'approval' => 'Audit access is assigned through the company role and cannot be granted as an employee-level module override.',
            ],
            [
                'title' => 'OVA Licence & Server',
                'section' => 'Licensing',
                'permissions' => ['company.settings.manage', 'users.manage', 'reports.view'],
                'purpose' => 'Each on-premises OVA is bound to one ANERP company branch and one installation. The appliance periodically validates its signed entitlement with the central ANERP licensing service.',
                'tasks' => [
                    'Check the installed branch and licence expiry from the dashboard licence badge.',
                    'Ask the company billing administrator to renew the branch subscription before expiry.',
                    'Keep ESXi, the VM, network, database backups and administrator credentials secure.',
                    'Open a support ticket with the installation ID and relevant error message if validation fails.',
                ],
                'hint' => 'A licence cannot be shared between branches or copied to another VM. A replaced server requires an activation reset by ANERP support.',
                'approval' => 'Only ANERP platform super-admins can issue, renew, suspend, revoke or reset a central branch licence.',
            ],
            [
                'title' => 'Support & Hourly Work',
                'section' => 'Support',
                'permissions' => ['users.manage', 'company.settings.manage', 'reports.view'],
                'purpose' => 'Company administrators can submit support cases for installation, licensing, billing, defects, training or feature requests.',
                'tasks' => [
                    'Provide a clear title, branch and reproducible description.',
                    'Do not include passwords, card numbers or unnecessary personal information.',
                    'Select billable work only when your company agrees to the displayed hourly charge.',
                    'Review the time entries and ticket total before paying an approved support charge.',
                ],
                'hint' => 'Support time is summed on the ticket and rounded up to whole hours. Non-billable support is kept separate from approved chargeable work.',
                'approval' => 'ANERP support staff record time. Only authorised ANERP administrators can set the hourly rate and mark support billing as ready.',
            ],
        ];

        $visible = collect($topics)->filter(function (array $topic) use ($request): bool {
            foreach ($topic['permissions'] as $permission) {
                if (CompanyAuthorizer::hasPermission($request, $permission)) return true;
            }
            return false;
        })->values();

        return view('help.index', [
            'topics' => $visible,
            'license' => $request->attributes->get('anerpLicense'),
        ]);
    }
}
