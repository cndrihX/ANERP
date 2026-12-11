# ANERP User Guide

This guide describes the current Laravel ERP delivered in the customer-owned ANERP OVA. The ERP's production records remain in the customer's local PostgreSQL database. The separate ANERP Web Platform manages online onboarding, subscriptions/licensing, payment review and support; its demo is synthetic and read-only.

## 1. Organisation and navigation

The normal data hierarchy is:

```text
ANERP installation / customer company
└── Company
    ├── Operating branches / locations
    │   ├── Departments and teams (HR records; descriptive, not access controls)
    │   └── Warehouses and bins
    ├── Users and company memberships
    │   ├── Company role (module and submodule permissions)
    │   ├── Optional operating-branch restriction
    │   └── Individual ordinary-access overrides (limited; never approval/admin bypass)
    ├── Business master data
    │   ├── Products, suppliers and customers
    │   ├── Chart of accounts and bank accounts
    │   └── Employees and payroll setup
    └── Transactions and controls
        ├── Procurement → receiving → supplier invoice matching → supplier payment
        ├── Inventory → movements / counts / valuation / transfers
        ├── Sales / POS → fulfilment / delivery → customer receipts
        ├── Finance / tax / reconciliation
        ├── HR → leave / attendance → payroll → payslips
        └── Reports / approvals / audit
```

Use the company selector to confirm the active company before entering a transaction. Your branch assignment may restrict which records you can see or change. A department name or HR job title does not grant application access; the active company membership and role do.

### Executable ERP module tree

The dashboard and this help page use `app/Support/CompanyModuleCatalog.php`. It is the source of truth for current module names, submodule names, route targets and read permissions. The tree below is permission-filtered at runtime: you only see modules and submodules your active company role can open.

| Module | Current submodules |
|---|---|
| Company Administration | Users & memberships; Roles & CRUD permissions; System & appliance settings; Approval workflows |
| Inventory & Warehousing | Products & catalogue; Warehouses; Stock movements; Stock counts & adjustments; Replenishment; Warehouse bins & quarantine; Transfer reconciliation |
| Procurement & Suppliers | Suppliers; Purchase orders; Supplier invoice matching; Import assessments; Supplier stock returns |
| Finance & Accounting | Finance overview; General ledger journals; Supplier bills; Customer invoices; Supplier payments; Customer receipts; Customer statements & reminders; Credit, debit notes & refunds; Supplier credit notes; Banking & reconciliation; Foreign exchange rates; GST summary; GST returns; GST withholding certificates; Section 65A withholding |
| Sales & Point of Sale | Sales orders; Customer price lists; Point of Sale; Customer sales returns; Delivery runs |
| Human Resources | Employee records; Leave management; Attendance |
| Payroll | Payroll runs; Payslips |
| Reporting & Analytics | Reports |
| Audit & Investigations | Finance; HR; Payroll; Sales & POS; Inventory & warehouse; Procurement; Users & memberships; System & security; Reporting & export |
| Integrations | EFTPOS provider connections |

Some Finance submodules are panels within the shared Finance workspace rather than separate menu pages. Audit is read-only and filtered by assigned audit scope. EFTPOS connection setup does not mean a live acquirer has certified the integration.

## 2. First sign-in and daily use

1. Sign in with the account issued by your Company Owner/Administrator. Complete MFA when prompted.
2. Confirm the active company and operating branch/location.
3. Open the dashboard. The module list is permission-filtered; the search box finds only screens your role can access.
4. Pin frequently used screens using the star control. Pinned shortcuts are personal to your account and active company.
5. Open a task, check the company/branch, reporting period, transaction date and source document before creating or updating records.
6. Save drafts while preparing work. Submit or request approval when the transaction is ready for review.
7. Check the Approvals inbox and Notifications for decisions, exceptions and follow-up actions.
8. Use Reports and Audit to review outcomes. Export only the data required for an authorised business purpose.

If a screen is missing, ask the Company Owner, Administrator or IT Manager to review your company role and branch assignment. Do not share another user's login or ask an administrator to bypass a protected approval.

## 3. Roles, permissions and approvals

Company access is managed under **Company Administration → Users & memberships**. The role designer is under **Roles & CRUD permissions**. The Company Owner/Administrator can create company memberships, assign roles and operating-branch restrictions, and review account status.

- **Read** opens a registered submodule; **Create**, **Update** and **Delete** are separate controls.
- Business actions such as submit, receive, match, approve, post, reconcile, dispatch and reverse have their own permission and workflow checks.
- User-level overrides are limited to ordinary grantable access. They cannot be used to self-grant posting, approval, audit, role-management or company-wide system rights.
- Maker-checker rules separate preparation from approval. A preparer must not approve their own protected transaction.
- Company-wide operations such as role administration, backup/restore and appliance settings require company-wide authority.

To maintain a clean approval trail, attach evidence, enter a meaningful reference and use the dedicated approval decision. Do not delete or edit posted accounting history to fix an error; use the supported reversal, credit note or adjustment workflow.

## 4. End-to-end business workflows

### Purchase to pay

1. Confirm the supplier record and payment/tax details.
2. Prepare a purchase order with the correct company, branch, supplier, products, units, quantities, delivery destination and supporting quotation.
3. Submit the purchase order for approval. The authorised approver reviews the supplier, price, budget/authority and delivery terms.
4. Record the physical goods received. Enter the actual quantities and document shortages, damage or rejected items.
5. Match the supplier invoice against the approved purchase order and goods receipt. Resolve quantity, price, GST and landed-cost differences before approval.
6. Prepare the supplier bill/payment. Apply the correct bank account, PGK amount, due date and allocation.
7. A separate authorised finance user posts the payment. Reconcile the bank transaction to the bank statement.

### Inventory, stock counts and transfers

1. Maintain product code, description, unit of measure, barcode and active status.
2. Confirm warehouses, locations and bins before receiving or dispatching stock.
3. Review stock movements and valuation layers after receipts, transfers, returns and adjustments.
4. Create stock counts against the correct warehouse and count date. Record observed quantities independently from the book quantity.
5. Submit count variances for review. The authorised approver checks evidence and reason before an adjustment is posted.
6. Use transfer dispatch and receipt steps to maintain the movement trail between warehouses. Reconcile items in transit and investigate discrepancies.
7. Use quarantine for damaged or disputed stock. Release or dispose only through the controlled quarantine action.

Do not use an inventory adjustment to hide an unrecorded receipt, dispatch or transfer. Record the source transaction first where applicable.

### Order to cash and POS

1. Confirm the customer, credit status, price list and sales branch.
2. Create the sales order with delivery and tax details. Obtain required sales approval, including any authorised price override.
3. Reserve/pick the order and record each dispatch scan. Investigate short-pick or damaged-item variance through its approval step.
4. Dispatch the goods and retain proof-of-delivery evidence. Use delivery runs for planned stops and delivery exceptions.
5. Record customer receipts and allocate them to the correct invoices or customer advances.
6. Reconcile EFTPOS settlement batches to transaction and bank records. Treat reversal cases as separately authorised records; do not edit the original receipt.
7. Issue customer statements/reminders and use credit notes/refunds for supported adjustments.

### Finance and period close

1. Maintain the chart of accounts, bank accounts and opening balances with finance approval.
2. Prepare journals, supplier bills and customer invoices with source references and supporting documents.
3. Confirm accounting period, branch, currency, tax treatment and account mapping before posting.
4. Have an independent authorised user review and post protected entries.
5. Reconcile bank accounts and EFTPOS settlements. Investigate unmatched items before close.
6. Review AP/AR ageing, customer/supplier credits and ledger control accounts.
7. Generate trial balance, profit and loss, balance sheet, cash flow and operational reports for the required dates.

### HR and payroll

1. Create or update employee records with approved identity, employment, department, branch and pay information.
2. Check that the employee login is linked to the correct active company membership. The employee record itself does not grant access.
3. Maintain attendance and leave records; employees submit their own leave where enabled and the assigned manager approves it.
4. Prepare the payroll run for the correct pay period. Review employee inclusion, earnings, allowances, deductions, leave, PAYE and superannuation inputs.
5. Resolve all validation warnings and compare control totals to the approved payroll source data.
6. An independent authorised Payroll HOD approves the run. The preparer must not approve their own run.
7. Review payslips and restrict access to confidential payroll information.

Payroll statutory calculations and contribution rules must be independently reviewed by an appropriately qualified PNG practitioner for the applicable period. A generated calculation or a recorded remittance is not proof that an external fund or authority accepted payment.

### PNG tax and statutory records

ANERP provides GST summaries/return preparation, GST withholding certificates, Section 65A notice and remittance workflows, and payroll-related statutory calculations. Before using them for a filing or payment:

- Verify the applicable period, current official requirements, approved rates and employee/supplier facts.
- Keep source invoices, notices, exemption/eligibility evidence, tax identifiers and payment references.
- Reconcile return schedules to control accounts and source transactions.
- Obtain independent review and retain filing/acceptance evidence from IRC/ITAS or the relevant fund/provider.

ANERP does not automatically submit a return to IRC/ITAS unless a separately verified supported production integration is demonstrated. Do not mark a draft as externally filed merely because a filing reference was entered.

## 5. Audit, reports and investigations

Reports are scoped to the active company and, where applicable, the assigned branch and period. Check filters before interpreting or exporting totals. Finance, payroll and inventory reports require their own module permissions.

Audit & Investigations is read-only. Department audit roles see only the scopes assigned to them; Company Owner/Administrator access to the full company audit is separately controlled. Audit evidence includes request actor, action, outcome and available state snapshots. A generic SQL write-attempt fingerprint can record that a write statement ran, but it does not prove a transaction committed. Do not interpret an attempted or rolled-back write as a completed business change.

## 6. Integrations and notifications

Company notifications appear in the notification inbox. Email delivery depends on a correctly configured company SMTP service. SMS requires a supported configured provider/gateway and valid recipient data. Check notification status and provider receipts; queued or locally accepted messages are not necessarily delivered.

EFTPOS provider settings are company-scoped. Before live use, obtain the provider's approved protocol, credentials, terminal configuration and certification. Local adapter/sandbox checks are not live acquirer certification.

## 7. Appliance, licence and recovery

A company-wide ANERP subscription covers the company's registered operating locations in the licensed installation. Branch assignments are ERP data-access controls, not separate branch licences. The online platform issues and validates entitlements; the OVA retains the production ERP records.

Only authorised administrators should change appliance settings, credentials, email, network, timezone, archive destination or system operations. Before a restore, confirm the target, maintenance window and safety backup. Never experiment with restore/repair against the live database.

- See [ESXi Deployment](ESXI_DEPLOYMENT.md) for VM and OVA provisioning.
- See [Operations Backup and Restore](OPERATIONS_BACKUP_RESTORE.md) for verified backups, files/key material, isolated restore and recovery evidence.
- See [Company Admin and Approval Operations](COMPANY_ADMIN_AND_APPROVALS.md) for role delegation, approval and audit safeguards.
- See [PNG Localisation](PNG_LOCALISATION.md), [PNG Payroll Statutory Rules](PNG_PAYROLL_STATUTORY_RULES.md) and [Section 65A](PNG_SECTION_65A.md) for the current implementation notes and review boundaries.
- See [Release Acceptance Checklist](RELEASE_ACCEPTANCE_CHECKLIST.md) before describing an installation or external integration as production-accepted.

## 8. Common questions

**I cannot see a module.** Check the active company, your role, submodule Read permission and operating-branch assignment. Ask your administrator; never share credentials.

**I can see a transaction but cannot approve or post it.** Entry and approval/posting are intentionally separate. Ask the relevant HOD or authorised approver to review it.

**A value looks wrong.** Check the source document, company, branch, date, currency, unit of measure and report period. Use the supported reversal/credit/adjustment process rather than changing a posted record.

**A notification says queued or accepted.** That may only confirm ANERP/provider submission. Check the provider delivery receipt and failed/retry state.

**The licence or server check failed.** Keep the installation ID and error detail, verify network/time/installation identity, then contact the company billing administrator or ANERP support. Do not copy licence secrets or activation keys into tickets.

**I need more access.** Ask a Company Owner/Administrator to review the job role and least-privilege access. Protected approval/posting and company-wide controls cannot be self-granted.

## 9. Product scope boundaries

The current release does not include the complete manufacturing/MRP/WIP, fixed-asset lifecycle/facilities/maintenance/field-service/rental, full CRM/customer portal/e-commerce, advanced governed BI, generic integration hub/workflow engine or advanced warehouse wave/batch picking and complete lot/serial/expiry traceability modules. Do not advertise or configure these as finished functions until they are separately delivered and accepted.
