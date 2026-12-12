# ANERP — On-Premises ERP and VMware ESXi OVA

ANERP is a multi-company enterprise resource planning system designed for Papua New Guinea businesses. This repository contains the **production Laravel ERP application, local database schema, company and branch access controls, licensing client, container runtime, installer, upgrade/backup tooling and VMware ESXi OVA export workflow**.

- **Repository:** [cndrihX/ANERP](https://github.com/cndrihX/ANERP), branch `main`
- **Online account/licensing platform:** [cndrihX/ANERP-WEB](https://github.com/cndrihX/ANERP-WEB)
- **Public website and client portal:** https://anerp-preview.vercel.app
- **Deployment model:** one customer-owned, on-premises VMware ESXi appliance per licensed installation.
- **PNG defaults:** PGK, Papua New Guinea (`PG`), `Pacific/Port_Moresby`.

> **Product boundary:** ANERP currently ships as an on-premises OVA. The online platform is for onboarding, company-wide licensing, payments, support and synthetic read-only evaluation. It is not the customer's production ERP database. A hosted/cloud ERP edition is a future product direction, not the present deployment.

## 1. System architecture and data plane

~~~mermaid
flowchart TB
  subgraph Online["ANERP Web Platform - Vercel"]
    Public["Public product site"]
    Staff["Platform super-admin and support team"]
    Buyer["Company buyer/client portal"]
    Demo["Synthetic read-only evaluation"]
    Central[("Central platform PostgreSQL")]
    Public --> Central
    Staff --> Central
    Buyer --> Central
    Demo --> Central
  end
  subgraph Customer["Customer-owned VMware ESXi"]
    VM["ANERP OVA - Ubuntu Server and Docker"]
    Nginx["Nginx reverse proxy"]
    Laravel["Laravel ERP application"]
    Local[("Customer-local PostgreSQL")]
    Redis[("Redis service/cache")]
    VM --> Nginx --> Laravel
    Laravel --> Local
    Laravel --> Redis
    Local --> Records["Finance, inventory, procurement, sales/POS, HR, payroll and operational data"]
  end
  Central -. "Company activation and signed entitlement validation" .-> Laravel
~~~

### This repository: on-premises OVA

- Laravel business application and Blade-based ERP interface.
- Customer-local PostgreSQL database and Redis-backed services.
- Company membership, operating branches, role/permission map and company audit trail.
- Local finance/accounting, inventory/valuation, procurement, sales/POS, warehouse, HR, payroll and reporting records.
- Central licence client, installation/VM fingerprint binding and local entitlement enforcement.
- Docker Compose runtime, Nginx/PHP configuration and first-install/upgrade scripts.
- VMware ESXi OVF/OVA export and checksum workflow, plus deployment, operations and recovery documentation.

### Separate repository: online Web Platform

The Web repository owns the public website, platform staff identities, company/buyer portal accounts, company onboarding metadata, TIN and document-verification metadata, subscriptions, payments/receipts, support tickets and notifications, plus the synthetic evaluation environment.

The Web database does **not** store the customer's production general ledger, stock ledger, purchase orders, sales/POS, employees or payroll. Those records remain in this OVA's local database. The demo dashboard is a read-only product preview, not a hosted trial ERP.

References: [Product and deployment boundaries](docs/PRODUCT_DEPLOYMENT_BOUNDARIES.md), [ESXi deployment](docs/ESXI_DEPLOYMENT.md), [backup and restore](docs/OPERATIONS_BACKUP_RESTORE.md), [external acceptance and release runbook](docs/EXTERNAL_ACCEPTANCE_AND_RELEASE_RUNBOOK.md), and the Web repository's [platform architecture](https://github.com/cndrihX/ANERP-WEB/blob/main/docs/WEB_PLATFORM.md).

## 2. Subscription and licence lifecycle

Each company purchases **one company-wide subscription and receives one company entitlement**. That subscription covers all of the company's registered operating locations, branches, departments and warehouses within the licensed installation. Branches remain internal ERP organisation/security scopes; they are not separately priced or separately activated. Historic branch-scoped entitlements, if present, remain restricted to their original registered branch until expiry; new purchases and renewals are company-wide.

| Plan | Entitlement term |
|---|---:|
| ANERP OVA Quarterly | 3 months |
| ANERP OVA Half-Year | 6 months |
| ANERP OVA Annual | 12 months |

The normal first-install sequence is:

1. The operator provisions the Ubuntu Server VM and prepares networking and Docker.
2. `deploy/bootstrap.sh` creates/preserves a protected `.env`, prepares the application image and checks the current central legal documents.
3. The operator accepts the required legal terms and the OVA activation client validates the company-wide subscription.
4. Bootstrap stops before starting the application/database stack if the licence, terms or central activation check is rejected, expired or unreachable.
5. After successful activation and container startup, migrations are applied.
6. The installer creates the licensed company, initial operating location and first local Company Admin.
7. The customer operator stores the credentials securely and completes operational hardening, monitoring and backup setup.

The platform signs entitlements with RS256. The OVA verifies signatures with the public key in `deploy/license-public-key.pem`. Entitlement claims bind company, plan, operating locations, installation ID, VM fingerprint and expiry. The platform private signing key must remain in the Web platform's server-side secret store and must never be copied into this repository. The documented signed offline validation window is limited to up to 72 hours; licence status and guard behavior must still be tested against the current implementation before each release.

## 3. ERP functional hierarchy and navigation tree

The hierarchy below describes the **implemented on-premises ERP business functions**. It is distinct from the source-code directory tree later in this README. Names and grouping are aligned with the executable catalogue in `app/Support/CompanyModuleCatalog.php`; the catalogue and registered Laravel routes remain the source of truth for available pages and permissions.

```text
ANERP — Customer-owned OVA
└── Company workspace
    ├── Company Administration
    │   ├── Users & memberships
    │   ├── Roles & CRUD permissions
    │   ├── System & appliance settings
    │   └── Approval workflows
    ├── Inventory & Warehousing
    │   ├── Products & catalogue
    │   ├── Warehouses
    │   ├── Stock movements
    │   ├── Stock counts & adjustments
    │   ├── Replenishment
    │   ├── Warehouse bins & quarantine
    │   └── Transfer reconciliation
    ├── Procurement & Suppliers
    │   ├── Suppliers
    │   ├── Purchase orders
    │   ├── Supplier invoice matching
    │   ├── Import assessments
    │   └── Supplier stock returns
    ├── Finance & Accounting
    │   ├── Finance overview
    │   ├── General ledger journals
    │   ├── Supplier bills
    │   ├── Customer invoices
    │   ├── Supplier payments
    │   ├── Customer receipts
    │   ├── Customer statements & reminders
    │   ├── Credit, debit notes & refunds
    │   ├── Supplier credit notes
    │   ├── Banking & reconciliation
    │   ├── Foreign exchange rates
    │   ├── GST summary and returns
    │   ├── GST withholding certificates
    │   └── Section 65A withholding
    ├── Sales & Point of Sale
    │   ├── Sales orders
    │   ├── Customer price lists
    │   ├── Point of Sale
    │   ├── Customer sales returns
    │   └── Delivery runs
    ├── Human Resources
    │   ├── Employee records
    │   ├── Leave management
    │   └── Attendance
    ├── Payroll
    │   ├── Payroll runs
    │   └── Payslips
    ├── Reporting & Analytics
    │   └── Reports
    ├── Audit & Investigations (read-only, scoped)
    │   ├── Finance audit
    │   ├── HR audit
    │   ├── Payroll audit
    │   ├── Sales & POS audit
    │   ├── Inventory & warehouse audit
    │   ├── Procurement audit
    │   ├── Users & memberships audit
    │   ├── System & security audit
    │   └── Reporting & export audit
    └── Integrations
        └── EFTPOS provider connections
```

### How the business areas connect

```mermaid
flowchart LR
    P[Procurement] --> R[Goods receipt]
    R --> I[Inventory / warehouse]
    I --> S[Sales / POS]
    S --> D[Dispatch / delivery]
    D --> AR[Customer receipts / AR]
    P --> AP[Supplier bills / AP]
    AP --> B[Banking / reconciliation]
    AR --> B
    AP --> GL[General ledger]
    AR --> GL
    I --> GL
    HR[HR / attendance / leave] --> PR[Payroll]
    PR --> GL
    GL --> T[GST / statutory schedules]
    GL --> RP[Reports]
    T --> RP
    P -.-> AU[Audit / approvals]
    I -.-> AU
    S -.-> AU
    GL -.-> AU
    PR -.-> AU
```

**Navigation and access rules**
- The dashboard shows only submodules that the current company role can read. The help page uses the same permission catalogue to display the relevant module tree and guides.
- Some Finance functions (journals, supplier bills and customer invoices) are panels inside the shared Finance workspace rather than independent dashboard shortcuts. This is intentional; it avoids duplicate links to the same Finance page.
- Company membership, company role and optional branch assignment govern access. Department/job-title text in HR records does not grant access.
- Audit is read-only and separately scoped by department. Integrations and EFTPOS setup do not imply that an external provider has completed live certification.
- The Web repository's synthetic evaluation is a separate read-only preview. It is not the live OVA and does not contain customer transaction data.

### In-product help and user documentation

Authenticated users can open **Guides & Help** from the ERP dashboard or navigate to `/help`. The help centre is role-aware and includes the available module tree, task guides, purchase-to-pay, order-to-cash, inventory control, finance close, HR/payroll, permissions, approvals, audit and appliance operations.

The maintained documentation set is:

| Guide | Purpose |
|---|---|
| [ERP User Guide](docs/ERP_USER_GUIDE.md) | Navigation, module tree, user roles, end-to-end business workflows, common questions and product boundaries. |
| [Company Admin and Approval Operations](docs/COMPANY_ADMIN_AND_APPROVALS.md) | Company memberships, roles, CRUD permissions, approval policies, audit and admin safeguards. |
| [Employee Governance and Company Controls](docs/EMPLOYEE_GOVERNANCE_AND_COMPANY_CONTROLS.md) | HR employee controls, approved custom fields, attachments, pricing, printers, session policy, offboarding and known integration limits. |
| [Operations Backup and Restore](docs/OPERATIONS_BACKUP_RESTORE.md) | Database and file protection, backup verification, isolated restore, scheduler and recovery evidence. |
| [ESXi Deployment](docs/ESXI_DEPLOYMENT.md) | VM preparation, OVA deployment and appliance operations. |
| [PNG Localisation](docs/PNG_LOCALISATION.md), [PNG Payroll Statutory Rules](docs/PNG_PAYROLL_STATUTORY_RULES.md), [Section 65A](docs/PNG_SECTION_65A.md) | PNG implementation notes and statutory review boundaries. |
| [Release Acceptance Checklist](docs/RELEASE_ACCEPTANCE_CHECKLIST.md) | Exact-commit CI and required external release evidence. |

The in-product help is a user-facing operating aid; the technical runbooks remain the operator/maintainer references. Statutory examples must be checked against current official requirements by a qualified PNG reviewer. A draft return, entered filing reference, local sandbox or mock hypervisor test is not proof of external acceptance.

## Visual Organization Architecture (Phase 2 foundation)

The feature is being developed in the isolated branch `feat/visual-org-auto-provisioning`. It adds a company-scoped graph draft, validation, immutable published snapshots and a first transactional compiler stage. The editor is linked from Company Administration → Organization Architecture.

- Draft graph state is JSONB and uses optimistic revision checks to prevent overwriting another administrator's work.
- Published versions retain the graph, validation report and compiler manifest; publishing is performed in a database transaction and is audit logged.
- The first compiler stage provisions or updates branches/retail sites, warehouses, departments/sub-departments and cost centres; it also persists employee reporting/escalation lines and warehouse-to-warehouse transfer routes when graph nodes reference existing employee/warehouse records.
- Existing users, company memberships and role permissions are not silently changed. Role/user assignment edges and approval-route edges are retained in the immutable graph snapshot and reported as deferred until their permission-safe integration with the existing RBAC and approval execution services is complete.
- The new schema adds department parent/branch metadata, cost centres, employee organizational assignments, reporting lines, transfer routes and monetary approval-limit records. Monetary limits are not yet wired into transaction approval execution.
- Graph editing uses the OVA's Blade/Tailwind visual language and an isolated SVG/DOM canvas; no global theme or dashboard styles are replaced.

**Release boundary:** this is a staged implementation, not yet a production-ready organization compiler. Apply migration `2026_12_12_000093_create_company_org_architecture_tables.php` only after the feature branch passes CI and a customer database backup is verified. Do not publish a live organization graph until role assignment, approval-route compilation, monetary limit enforcement, branch RLS/query coverage and full rollback/restore tests have passed.

## 4. Local company roles and permission model

The OVA's company roles are defined in `app/Support/CompanyPermissionMap.php`. Membership is attached to a company; the selected company is validated by `EnsureCompanyAccess`. A user's operating-location assignment further scopes records where a branch/location restriction applies. Company-wide administration is distinct from branch-scoped operating access.

| Role family / role codes | Responsibility and typical authority |
|---|---|
| Company owner / administrator: `owner`, `admin` | Full company authority, including company settings, user/role administration, audit access and all operational modules. These are company-level roles and protected from role-editor changes. |
| IT Manager: `it_manager` | Company-wide IT and access administration, including company settings, users, roles, audit and reports. Delegation is limited to permissions the IT Manager already holds. |
| Finance Head of Department: `finance_hod` | Finance creation, posting and reconciliation; FX management/approval; AP invoice approval; reports. |
| General Ledger Finance Manager: `finance_manager_gl` | Finance view/create, reconciliation and reporting; does not receive protected finance-post approval. |
| Accounts Payable Finance Manager: `finance_manager_ap` | Finance view/create, supplier/procurement visibility and invoice matching; AP workflow support without protected final approval. |
| Accounts Receivable Finance Manager: `finance_manager_ar` | Finance and sales visibility plus ordinary finance creation. |
| Cost Controller: `cost_controller` | Read-only oversight across finance, inventory, procurement and sales, with report/export access. |
| Accountant: `accountant` | Finance create/read, procurement visibility and supplier invoice matching; posting remains protected. |
| Legacy Finance Manager: `finance_manager` | Backward-compatible finance role with non-approving access; use `finance_hod` for posting authority. |
| HR Head of Department: `hr_hod` | HR management, employee administration, leave approval and HR reporting. |
| Payroll Head of Department: `payroll_hod` | Payroll viewing, preparation, approval and payroll reporting. |
| Combined HR/Payroll HOD: `hr_payroll_hod` | Combined HR management, leave approval, payroll preparation/approval and reporting; retained for businesses that combine both functions. |
| HR Manager / HR Staff: `hr_manager`, `hr_staff` | HR operations; HR Manager can manage employees and submit/handle leave, while HR Staff has view and leave-submission access. |
| Payroll Manager / Payroll Staff: `payroll_manager`, `payroll_staff` | Payroll viewing/processing as mapped; payroll approval is reserved to the HOD/authorised role. |
| Employee: `employee` | Submit own leave request; no general module administration. |
| Procurement HOD: `procurement_hod` | Purchasing creation/submission/receiving, PO approval, invoice matching/approval and related inventory visibility. |
| Procurement Manager: `procurement_manager` | Create/submit/receive procurement and perform invoice matching; approval remains protected. |
| Procurement Approver: `procurement_approver` | Review/approve procurement orders and supplier invoices, with read/report access. |
| Purchasing Staff: `purchasing_staff` | View, create and submit purchase orders; no protected approval. |
| Merchandising HOD / Manager / Staff: `merchandising_hod`, `merchandising_manager`, `merchandising_staff` | Merchandising product/catalogue workflows at HOD, manager or staff level; HOD owns approval authority. |
| Sales Regional Sales Manager: `sales_rsm` | Sales approval and reporting. |
| Sales Manager: `sales_manager` | Sales creation, fulfilment, pricing management, inventory visibility and reports. |
| Sales Staff / Cashier: `sales_staff`, `sales_cashier` | Sales viewing, transaction creation and fulfilment/POS operations within grants. |
| Sales Approver: `sales_approver` | Sales approval authority and read/report access. |
| Warehouse HOD: `warehouse_hod` | Warehouse and inventory management, receiving, dispatch, transfer and protected stock-adjustment approval; related procurement/sales fulfilment access. |
| Warehouse Manager: `warehouse_manager` | Warehouse/inventory management, receiving, dispatch, transfers and fulfilment; protected adjustment approval remains restricted. |
| Warehouse Staff: `warehouse_staff` | Warehouse and inventory visibility. |
| Dispatch Staff: `dispatch_staff` | Dispatch operations and associated sales fulfilment. |
| Receiving Staff: `receiving_staff` | Warehouse/procurement receiving and inventory receipt operations. |
| Legacy Inventory Manager: `inventory_manager` | Inventory management, receiving, transfer and procurement receipt visibility. |
| Viewer: `viewer` | Read-only inventory, procurement and reporting access. |

### Company-defined roles and module/submodule designer

The role catalogue is stored per company in the local `company_roles` table. Open **Company access → Roles & module access** or visit `/company/roles`. A user must hold both `users.manage` and `roles.manage` and have company-wide access to administer it.

The designer supports:

- Creating company-specific roles with a unique name and description (for example, Branch IT Manager, Finance Supervisor or Payroll Viewer).
- Renaming and editing the description of built-in profiles such as Finance HOD, HR HOD, Payroll HOD, Payroll Manager and IT Manager.
- Independently allowing Read, Create, Update and Delete for each registered module and submodule. Workflow permissions such as receive, match, approve, post and export remain separate controls.
- Provisioning new company accounts or assigning existing accounts directly from Company access. The selected role applies to the company membership; branch assignment remains a separate data-scope control. New accounts receive a time-limited password setup link through company SMTP.
- Removing a custom role only when no active member or pending invitation uses it. Built-in Owner and Administrator profiles cannot be deleted or edited.

**Security boundary:** a role manager can delegate only permissions already granted to their own company role. A delegated IT Manager cannot grant themselves Finance posting or Payroll approval unless those permissions have first been granted by a Company Owner/Administrator. The role editor also preserves the OVA's route-level checks: hiding a menu entry does not replace server-side authorisation. Role changes are written to the company audit log.

The executable navigation catalogue is `app/Support/CompanyModuleCatalog.php`. It maps each current module/submodule to an existing Laravel named route and registered permission codes. To add a genuinely new software module or submodule, a maintainer must add its page/controller and named route, register its permissions and add the route-to-permission mapping before the company role designer can grant access to it. The company admin can then allow or disallow those registered capabilities per role; the UI cannot invent arbitrary routes or bypass route middleware.

Tenant role permissions are resolved by `CompanyRoleService` and `CompanyPermissionMap`. Per-user overrides are limited to ordinary grantable permissions; they cannot grant Audit scope, approval powers, security/system controls or company-wide administration.

### Permission enforcement rules

- The protected ERP route group applies authentication, active-company membership, MFA verification, active licence, company permission mapping and company activity audit middleware.
- The role map has an explicit allow-list of known permission codes. Unmapped/unknown permissions are denied. Company role grants are constrained to permissions already held by the actor; only an owner or administrator can delegate higher-level authority.
- Explicit per-user overrides may add ordinary day-to-day access only. They cannot grant protected approval, posting, audit, role-management or company-wide security/settings permissions.
- A per-user explicit deny takes precedence over ordinary role access.
- Protected approvals include inventory adjustment approval, procurement/merchandising approval, finance posting and FX approval, sales approval/price override, leave approval, payroll approval, company user/role administration, audit visibility and company settings.
- Company and branch/location scoping are data-access controls, not separate licence purchases. Company-wide actions require the appropriate company-wide role/access.

The implementation source of truth is `CompanyModuleCatalog`, `CompanyRoleService`, `CompanyPermissionMap`, `CompanyAuthorizer`, `EnsureCompanyPermission` and `EnsureCompanyAccess`; this table is a readable role guide, not a substitute for those guards.

### Audit, approval workflows and appliance operations

- **Department Audit:** Open Audit & Investigations at `/audit`. Company Owner/Administrator retain the full company history at `/company/audit`; Audit HOD/Manager/Staff roles see only the `audit.view.<scope>` departments assigned to them. Audit roles are read-only.
- **Per-action approvals:** Open Company Administration → Approval workflows at `/company/approval-policies`. Configure Require approval, Approver/HOD roles and Direct-action roles separately for each module, submodule and Create/Update/Delete action. CRUD permission is still required before a request can be submitted.
  Draft/request creation for native workflows (journals, leave, payroll runs, sales orders, purchase orders and stock counts) remains available as a draft/pending request; the existing HOD posting/decision approval controls the actual business transaction so users do not receive two sequential approval queues.
  Native posting/approval/receiving/dispatch/reconciliation state transitions also stay on their dedicated module authorization paths; the generic CRUD queue does not intercept them a second time.
- **Notifications:** Approval requests appear in the local notification inbox. Email depends on company SMTP. SMS depends on the enabled HTTPS gateway, credentials and linked employee mobile number.
- **Files in approvals:** Uploaded evidence is encrypted in private staging and is available to the request owner and assigned approvers while pending or execution-failed. The current limits are 10 files, 25 MiB per file and 50 MiB total.
- **System settings:** Configure SMTP, guest IP/DNS/hostname, timezone/NTP, archive destination and retention at `/company/system-settings`. Network changes are delivered as a root-run Ubuntu guest script with a 120-second Netplan confirmation/rollback; they are not applied directly by the browser.
- **Database/system operations:** The Company Admin page provides verified backup, restore with pre-restore safety backup, repair/reindex, cache clear, DNS/ping diagnostics, log view, scheduler view and central license revalidation. Each operation has its own permission.
- **Midnight schedule:** The dedicated Compose scheduler creates a verified PostgreSQL backup at 00:00 and runs database maintenance at 00:20 PNG time. Maintenance stops if today's verified backup is missing.
- **Offboarding:** Resign the company role first. The archive-before-delete flow encrypts/checksums associated company records and refuses deletion if the archive cannot be written or the user still has other company memberships.

Detailed operator instructions, role examples, approval behavior, current safeguards and known reversal limits are in [Company Admin, Audit and Approval Operations](docs/COMPANY_ADMIN_AND_APPROVALS.md). Backup, restore and maintenance instructions are in [Operations Backup and Restore](docs/OPERATIONS_BACKUP_RESTORE.md).

## 5. Browser route catalogue

The production ERP uses Laravel session-based browser routes from `routes/web.php`. The complete operational route surface is listed below. Parameter names in braces correspond to Laravel route parameters. Unless stated otherwise, module routes are protected by the common ERP middleware stack described above.

### Authentication, password recovery, MFA and utility routes

| Method | Route | Purpose / access |
|---|---|---|
| GET | `/login` | Render local OVA sign-in; guest only. |
| POST | `/login` | Authenticate local user; login throttling enabled. |
| POST | `/logout` | End authenticated session. |
| POST | `/company/select` | Select an active company membership for the session. |
| GET, POST | `/forgot-password` | Request a time-limited password recovery through the associated company SMTP profile; throttled. |
| GET | `/reset-password/{token}` | Open the time-limited password reset form. |
| POST | `/reset-password` | Complete password reset and invalidate active sessions; throttled. |
| GET, POST | `/mfa/challenge` | Render and verify the authenticated user's MFA challenge; throttled. |
| GET | `/license/renewal` | Show licence renewal/support path to an authenticated, active-company, MFA-verified user (not inside the operational licence-only group). |
| GET | `/help` | Company help information for an authenticated, active-company, MFA-verified user. |
| GET | `/` | Authenticated ERP dashboard; requires active company, MFA, active licence and permission middleware. |
| GET | `/security/mfa` | MFA settings page. |
| POST | `/security/mfa/setup` | Begin MFA enrolment. |
| POST | `/security/mfa/confirm` | Confirm MFA enrolment. |
| POST | `/security/mfa/disable` | Disable MFA subject to the controller's security checks. |

### Company administration and audit

| Method | Route | Purpose |
|---|---|---|
| GET | `/company/users` | List company memberships and staff. |
| POST | `/company/users` | Create a company login and assign its role/branch; send a time-limited password setup link through the company's SMTP profile. Public registration is not provided. |
| PATCH | `/company/users/{user}` | Update company membership, role, branch or active state. |
| PATCH | `/company/users/{user}/permissions` | Manage permitted user-level permission overrides. |
| POST | `/company/users/{user}/resign-role` | Resign the user's company role and disable the membership before offboarding. |
| DELETE | `/company/users/{user}` | Archive the user's related company records, then delete the login. Role resignation and offboarding of other company memberships are required first. |
| DELETE | `/company/invitations/{invitation}` | Revoke a pending/legacy company invitation. |
| GET | `/audit` and `/audit/{scope}` | Separate read-only departmental Audit & Investigations pages, gated by scoped Audit role permissions. |
| GET | `/company/audit` | Owner/Administrator full company audit history. |
| GET, POST | `/company/system-settings` | View and update SMTP, guest host/network profile, timezone/NTP, backup retention and other local appliance settings. |
| POST | `/company/system-settings/test-smtp` | Send one test message through the saved company SMTP profile. |
| GET, POST | `/company/approval-policies` | Configure per-submodule Create/Update/Delete approval and direct-action role policies. |
| GET | `/approvals` and `/approvals/{approval}` | View the submitting user's requests and authorised approvers' requests. |
| POST | `/approvals/{approval}/approve`, `/reject`, `/cancel`, `/reverse` | Execute or reject pending changes, cancel own pending request, or run a supported module-specific reversal. |
| GET | `/notifications` | View company-scoped in-app notifications. |
| POST | `/company/system-operations/{operation}` | Run permission-gated backup, restore, repair, cache, ping and licence operations. |
| GET | `/company/system-operations/{schedule,logs,host-config}` | View schedule/logs or download a root-run guest network/NTP script. |
| GET | `/company/roles` | Open the company-scoped role and module/submodule designer; requires `users.manage`, `roles.manage` and company-wide access. |
| POST | `/company/roles` | Create a custom named role from registered module permission codes. |
| PATCH | `/company/roles/{roleCode}` | Rename or update a role's description and module/submodule permissions. Owner/Administrator security profiles are protected. |
| DELETE | `/company/roles/{roleCode}` | Delete an unused custom role. Built-in profiles and roles assigned to members or pending invitations cannot be deleted. |

### EFTPOS provider settings and inbound provider hooks

| Method | Route | Purpose |
|---|---|---|
| GET, POST | `/settings/eftpos-providers` | List and configure tenant EFTPOS provider connections. |
| PATCH | `/settings/eftpos-providers/{connection}` | Update provider connection settings. |
| POST | `/settings/eftpos-providers/{connection}/rotate-endpoint` | Rotate the inbound endpoint credential/key. |
| POST | `/settings/eftpos-providers/{connection}/certify` | Run the provider adapter certification workflow. |
| POST | `/webhooks/eftpos/connections/{endpointKey}` | Receive a connection-specific EFTPOS callback. CSRF is disabled for the provider endpoint; request throttling and provider authentication/validation are handled by the webhook flow. |
| POST | `/webhooks/eftpos/{provider}/adapter` | Receive an adapter-normalised provider event. |
| POST | `/webhooks/eftpos/{provider}` | Receive a provider-specific EFTPOS event. |

### Inventory and warehouse

| Method | Route | Purpose |
|---|---|---|
| GET, POST | `/inventory/products` | List/create products. |
| GET, POST | `/inventory/warehouses` | List/create warehouses. |
| GET | `/inventory/replenishment` | Review warehouse replenishment needs. |
| POST | `/inventory/replenishment/levels` | Configure replenishment thresholds. |
| POST | `/inventory/replenishment/purchase-order` | Create a replenishment purchase order. |
| GET, POST | `/inventory/bins` | List/create warehouse bins. |
| GET | `/inventory/bins/balances.csv` | Export bin balances. |
| POST | `/inventory/bins/putaway` | Put received stock away into bins. |
| POST | `/inventory/bins/replenishment-rules` | Save bin replenishment rules. |
| POST | `/inventory/bins/replenishment-rules/{rule}/run` | Execute a bin replenishment rule. |
| POST | `/inventory/bins/transfer` | Transfer stock between bins. |
| POST | `/inventory/bins/quarantine` | Create a stock quarantine case. |
| POST | `/inventory/bins/quarantine/{case}/release` | Release quarantined stock. |
| POST | `/inventory/bins/quarantine/{case}/dispose` | Dispose quarantined stock. |
| POST | `/inventory/bins/cycle-counts` | Create a bin cycle count. |
| POST | `/inventory/bins/cycle-counts/{count}/approve` | Approve a bin cycle count. |
| GET, POST | `/inventory/movements` | List/create stock movements. |
| GET, POST | `/inventory/counts` | List/create inventory counts. |
| POST | `/inventory/counts/{count}/submit` | Submit an inventory count for approval. |
| POST | `/inventory/counts/{count}/approve` | Approve an inventory count. |
| POST | `/inventory/costing` | Change/configure inventory valuation method. |
| POST | `/inventory/transfers` | Create an inter-warehouse stock transfer. |
| POST | `/inventory/transfers/{transfer}/dispatch` | Dispatch a stock transfer. |
| POST | `/inventory/transfers/{transfer}/receive` | Receive a stock transfer. |
| GET | `/inventory/transfers/reconciliation` | Review transfer reconciliation. |
| GET | `/inventory/transfers/reconciliation.csv` | Export transfer reconciliation. |

### Procurement and supplier controls

| Method | Route | Purpose |
|---|---|---|
| GET, POST | `/procurement/suppliers` | List/create suppliers. |
| GET, POST | `/procurement/orders` | List/create purchase orders. |
| POST | `/procurement/orders/{order}/submit` | Submit a purchase order. |
| POST | `/procurement/orders/{order}/approve` | Approve a purchase order; protected procurement permission required. |
| POST | `/procurement/orders/{order}/lines/{line}/receive` | Receive a purchase-order line into inventory. |
| GET | `/procurement/matching` | Review supplier invoice matching. |
| POST | `/procurement/matching/{bill}` | Match a supplier invoice/bill to purchasing records. |
| POST | `/procurement/matching/{bill}/approve` | Approve the supplier invoice match. |
| GET, POST | `/procurement/import-assessments` | List/create import/customs assessments. |
| GET, POST | `/procurement/stock-returns` | List/create supplier stock returns. |
| POST | `/procurement/stock-returns/{return}/post` | Post a supplier stock return. |
| POST | `/procurement/stock-returns/{return}/cancel` | Cancel a supplier stock return. |

### Human resources and payroll

| Method | Route | Purpose |
|---|---|---|
| GET | `/hr` | HR workspace and employee overview. |
| POST | `/hr/employees` | Create an employee record. |
| POST | `/hr/super-participation` | Configure voluntary superannuation participation. |
| POST | `/hr/leave-types` | Create/configure leave types. |
| POST | `/hr/leave` | Submit a leave application. |
| POST | `/hr/leave/{leave}/decision` | Approve/reject a leave application; approval is protected. |
| POST | `/hr/attendance` | Record attendance. |
| GET, POST | `/payroll` | View payroll runs and create a payroll run. |
| POST | `/payroll/{run}/approve` | Approve a payroll run; payroll approval permission required. |
| GET | `/payroll/payslips/{line}` | View an authorised payslip. |

### Finance, accounting, tax, GST, payments and receivables

| Method | Route | Purpose |
|---|---|---|
| GET | `/finance` | Finance dashboard and accounting workspace. |
| GET | `/finance/eftpos-reconciliation` | Review EFTPOS settlement/reconciliation state. |
| GET | `/finance/eftpos-reconciliation.csv` | Export EFTPOS reconciliation. |
| GET, POST | `/finance/fx-rates` | List and add foreign exchange rates. |
| POST | `/finance/fx-rates/{rate}/approve` | Approve an FX rate; protected FX approval. |
| POST | `/finance/tax-settings` | Save company tax/GST settings. |
| GET | `/finance/gst-summary` | View GST summary. |
| GET, POST | `/finance/gst-withholding-certificates` | List/create customer GST withholding certificates. |
| POST | `/finance/gst-withholding-certificates/{certificate}/verify` | Verify a withholding certificate. |
| POST | `/finance/gst-withholding-certificates/{certificate}/reverse` | Reverse a certificate. |
| GET, POST | `/finance/gst-returns` | List/create GST returns. |
| POST | `/finance/gst-returns/{gstReturn}/approve` | Approve a GST return. |
| POST | `/finance/gst-returns/{gstReturn}/file` | Mark/file an approved GST return. |
| GET | `/finance/gst-returns/{gstReturn}/schedule.csv` | Export a GST return schedule. |
| POST | `/finance/customers` | Create a customer finance record. |
| POST | `/finance/journals` | Create a general journal. |
| POST | `/finance/journals/{journal}/post` | Post a journal; finance posting is protected. |
| POST | `/finance/bills` | Create a supplier bill. |
| POST | `/finance/bills/{bill}/post` | Post a supplier bill. |
| POST | `/finance/invoices` | Create a customer invoice. |
| POST | `/finance/invoices/{invoice}/post` | Post a customer invoice. |
| GET | `/finance/customers/{customer}/statement.csv` | Download customer statement as CSV. |
| GET | `/finance/customers/{customer}/statement.pdf` | Download customer statement as PDF. |
| POST | `/finance/customers/{customer}/statement/email` | Email a customer statement. |
| GET | `/finance/customers/{customer}/statement/deliveries` | View statement delivery history. |
| PATCH | `/finance/customers/{customer}/reminders` | Update customer overdue-reminder settings. |
| GET | `/finance/customer-reminders` | View overdue reminder history. |
| GET, POST | `/finance/payments` | List/create supplier payment records. |
| POST | `/finance/payments/{payment}/post` | Post a supplier payment. |
| POST | `/finance/payments/{payment}/cancel` | Cancel a supplier payment. |
| GET | `/finance/section-65a` | View Section 65A withholding workspace. |
| POST | `/finance/section-65a/notices` | Create a withholding notice. |
| POST | `/finance/section-65a/notices/{notice}/activate` | Activate a withholding notice. |
| POST | `/finance/section-65a/notices/{notice}/revoke` | Revoke a withholding notice. |
| GET | `/finance/section-65a/notices/{notice}/document` | Download a withholding notice document. |
| GET | `/finance/section-65a/notices/{notice}/revocation-document` | Download a revocation document. |
| POST | `/finance/section-65a/remittances` | Create a withholding remittance. |
| POST | `/finance/section-65a/remittances/{remittance}/post` | Post a remittance. |
| POST | `/finance/section-65a/remittances/{remittance}/cancel` | Cancel a remittance. |
| POST | `/finance/section-65a/remittances/{remittance}/supplier-advice` | Record supplier advice/notification. |
| GET | `/finance/section-65a/remittances/{remittance}/supplier-listing.csv` | Export remittance supplier listing. |
| GET, POST | `/finance/supplier-credit-notes` | List/create supplier credit notes. |
| POST | `/finance/supplier-credit-notes/{creditNote}/post` | Post a supplier credit note. |
| POST | `/finance/supplier-credit-notes/{creditNote}/cancel` | Cancel a supplier credit note. |
| GET, POST | `/finance/credit-notes` | List/create customer credit notes. |
| POST | `/finance/credit-notes/{creditNote}/post` | Post a customer credit note. |
| POST | `/finance/credit-notes/{creditNote}/cancel` | Cancel a customer credit note. |
| GET, POST | `/finance/debit-notes` | List/create customer debit notes. |
| POST | `/finance/debit-notes/{debitNote}/post` | Post a customer debit note. |
| POST | `/finance/debit-notes/{debitNote}/cancel` | Cancel a customer debit note. |
| GET, POST | `/finance/refunds` | List/create customer refunds. |
| POST | `/finance/refunds/{refund}/post` | Post a refund. |
| POST | `/finance/refunds/{refund}/cancel` | Cancel a refund. |
| GET, POST | `/finance/receipts` | List/create customer receipts. |
| POST | `/finance/receipts/{receipt}/post` | Post a customer receipt. |
| POST | `/finance/receipts/{receipt}/cancel` | Cancel a customer receipt. |
| POST | `/finance/receipts/{receipt}/allocate-advance` | Allocate a receipt advance. |
| POST | `/finance/receipts/{receipt}/reverse` | Reverse a customer receipt. |
| POST | `/finance/bank-accounts` | Create a bank account. |
| POST | `/finance/bank-transactions` | Record a bank transaction. |
| POST | `/finance/bank-accounts/{bankAccount}/reconcile` | Reconcile a bank account. |

### Sales, POS, dispatch, delivery and customer returns

| Method | Route | Purpose |
|---|---|---|
| GET | `/sales/pos` | POS workspace and till overview. |
| POST | `/sales/pos/sessions` | Open a POS session. |
| POST | `/sales/pos/sessions/{session}/sales` | Record a POS sale. |
| POST | `/sales/pos/sessions/{session}/close` | Close a POS session. |
| POST | `/sales/pos/eftpos-reversals` | Create an EFTPOS reversal case. |
| POST | `/sales/pos/eftpos-reversals/{case}/post` | Post an EFTPOS reversal. |
| POST | `/sales/pos/eftpos-reversals/{case}/cancel` | Cancel an EFTPOS reversal. |
| POST | `/sales/pos/eftpos-settlements` | Create an EFTPOS settlement record. |
| POST | `/sales/pos/eftpos-settlements/{settlement}/post` | Post a settlement. |
| POST | `/sales/pos/eftpos-settlements/{settlement}/cancel` | Cancel a settlement. |
| POST | `/sales/pos/sessions/{session}/refunds` | Create a POS refund. |
| POST | `/sales/pos/refunds/{refund}/post` | Post a POS refund. |
| POST | `/sales/pos/refunds/{refund}/cancel` | Cancel a POS refund. |
| POST | `/sales/pos/sessions/{session}/voids` | Create a POS void. |
| POST | `/sales/pos/voids/{void}/post` | Post a POS void. |
| POST | `/sales/pos/voids/{void}/cancel` | Cancel a POS void. |
| GET, POST | `/sales/returns` | List/create customer sales returns. |
| POST | `/sales/returns/{salesReturn}/post` | Post a customer sales return. |
| POST | `/sales/returns/{salesReturn}/cancel` | Cancel a customer sales return. |
| GET, POST | `/sales/delivery-runs` | List/create delivery runs. |
| POST | `/sales/delivery-runs/{run}/start` | Start a delivery run. |
| POST | `/sales/delivery-runs/{run}/complete` | Complete a delivery run. |
| POST | `/sales/delivery-runs/{run}/cancel` | Cancel a delivery run. |
| POST | `/sales/delivery-runs/{run}/stops/{stop}/arrive` | Record arrival at a delivery stop. |
| POST | `/sales/delivery-runs/{run}/stops/{stop}/fail` | Record a failed delivery stop. |
| GET | `/sales/delivery-runs/{run}/sheet` | Render/download a delivery run sheet. |
| GET, POST | `/sales/orders` | List/create sales orders. |
| GET | `/sales/orders/backorders.csv` | Export sales backorders. |
| POST | `/sales/orders/{order}/approve` | Approve a sales order. |
| POST | `/sales/orders/{order}/fulfill` | Fulfil a sales order. |
| POST | `/sales/orders/{order}/cancel` | Cancel a sales order. |
| GET, POST | `/sales/price-lists` | List/create customer price lists. |
| POST | `/sales/price-lists/items` | Set a product price-list item. |
| POST | `/sales/price-lists/customers/{customer}/assign` | Assign a price list to a customer. |
| POST | `/sales/orders/{order}/dispatches` | Create a sales dispatch. |
| GET | `/sales/dispatches/{dispatch}/pick-list.csv` | Export dispatch pick list. |
| POST | `/sales/dispatches/{dispatch}/variances` | Report a dispatch variance. |
| POST | `/sales/dispatch-variances/{variance}/approve` | Approve a dispatch variance. |
| POST | `/sales/dispatch-variances/{variance}/reject` | Reject a dispatch variance. |
| POST | `/sales/dispatches/{dispatch}/scans` | Record dispatch scan/pick activity. |
| POST | `/sales/dispatches/{dispatch}/dispatch` | Dispatch the goods. |
| POST | `/sales/dispatches/{dispatch}/cancel` | Cancel a dispatch. |
| POST | `/sales/dispatches/{dispatch}/pod` | Submit proof of delivery. |
| GET | `/sales/dispatches/{dispatch}/pod-evidence/{attachment}` | Retrieve authorised proof-of-delivery evidence. |

### Reporting

| Method | Route | Purpose |
|---|---|---|
| GET | `/reports` | View management and operational reports. |
| GET | `/reports/export` | Export report data subject to report-export permission. |

## 6. Application components and technical responsibilities

| Component | Main source area | Responsibility |
|---|---|---|
| Console commands | `app/Console/Commands/` | Installation, licence activation/checks, EFTPOS adapter certification and scheduled customer overdue reminders. |
| HTTP controllers | `app/Http/Controllers/` | Translate authenticated browser requests into domain operations for company admin, finance, inventory, procurement, POS/sales, HR, payroll, GST, suppliers, warehouses, reporting and licensing. |
| Middleware | `app/Http/Middleware/` | Enforce company membership/selection, branch scoping, permissions, active licence, MFA and append-only company activity auditing. |
| Eloquent models | `app/Models/` | Represent company/user/branch, customer/supplier, products, orders, invoices, receipts, journals, stock, warehouse/bin, HR and payroll entities. |
| Domain services | `app/Services/` | Inventory costing/ledger posting, landed cost, payroll/statutory calculations, procurement tax, FX/reporting, licence integration and TOTP. |
| EFTPOS adapter contract | `app/Contracts/`, `app/Data/`, `app/Services/Eftpos/` | Normalise provider events and isolate each EFTPOS provider through a registry/adapter contract. |
| Authorization support | `app/Support/` | Company authorizer, permission matrix and inventory ledger helpers. |
| Configuration | `config/` | ANERP central licence settings, public key location and EFTPOS provider configuration. |
| Database schema | `database/migrations/` | Local ERP schema evolution, tenant/company relationships, finance, inventory, sales, HR/payroll and statutory extensions. |
| User interface | `resources/views/` | Blade pages grouped by authentication, company admin, finance, help, HR, inventory, licence, MFA, payroll, procurement, reports, sales and EFTPOS settings. |
| Deployment runtime | `deploy/`, `docker-compose.yml` | Container image, Nginx/PHP settings, licence bootstrap, controlled upgrade, backup artifacts and ESXi OVA packaging. |
| Automated tests | `tests/Feature/`, `tests/Unit/` | Company and branch isolation, role access, finance/inventory workflows, payroll, tax, POS, provider adapters and domain calculators. |
| Historical web preview | `web-preview/` | Retained Next.js compatibility mirror for transitional workflows/tests; not the canonical Vercel project source. Maintain the canonical online platform in the separate Web repository. |

## 7. Deployment and operations

### Runtime baseline

The documented guest baseline is Ubuntu Server 24.04 LTS, Docker Engine with Compose v2, Laravel 12 / PHP 8.4, PostgreSQL 17, Redis 7 and Nginx. The documented ESXi planning host has 128 GB physical RAM; an initial VM planning profile is 16 vCPU, 48 GB RAM, 1 TB thin-provisioned virtual disk on SSD-backed storage and one server-VLAN vNIC. This is a sizing starting point, not a certified capacity result. Measure host contention, datastore performance, concurrency and recovery requirements before production.

### Clean install

From an authorised VM with Docker, Compose, OpenSSL and Python 3 installed:

~~~bash
git clone https://github.com/cndrihX/ANERP.git
cd ANERP
chmod +x deploy/bootstrap.sh
./deploy/bootstrap.sh
docker compose ps
docker compose logs --tail=100 app web db redis
~~~

The bootstrap preserves an existing non-placeholder database password and Laravel APP_KEY. It generates these only when required, checks current legal terms and company-wide licence before starting the main service stack, applies migrations and creates the first licensed company/location/admin. Do not rerun first-admin installation against an existing production company.

### Controlled upgrade and backup

~~~bash
chmod +x deploy/upgrade.sh
./deploy/upgrade.sh
~~~

The upgrade script creates restricted-permission backups of the PostgreSQL database, persistent application storage and `.env`, enables maintenance mode, rebuilds app/web images, applies migrations and reopens the application. Configure `ANERP_BACKUP_DIR` for a secure staging directory and copy encrypted backups off-host. A failed migration does not automatically reverse a partially applied database migration.

Read [OPERATIONS_BACKUP_RESTORE.md](docs/OPERATIONS_BACKUP_RESTORE.md) before recovery. Restore into a fresh isolated database/VM first; never test restoration against the live company database. Preserve the Laravel APP_KEY and database credentials securely—rotating APP_KEY on a live installation can make encrypted values unreadable.

### VMware OVA export

`deploy/export-esxi-ova.sh` exports an **already installed, powered-off and validated VM** using VMware govmomi `govc`. It packages the OVF descriptor/disks into an OVA, validates the archive and writes a SHA-256 checksum. It does not create the VM or install Ubuntu/ANERP from source.

Required secure environment values are `GOVC_URL`, `GOVC_USERNAME`, `GOVC_PASSWORD` and `ANERP_ESXI_VM`. Run from an authorised export host with network access to ESXi/vCenter and `govc` installed. Do not put credentials into repository files, command history or CI logs.

Before calling an appliance release verified, import it into a non-production ESXi inventory and test hardware/firmware compatibility, network mapping, boot, service health, HTTP availability, database persistence, activation, backup/restore, resource utilisation and checksum integrity. Mock-`govc` CI tests verify packaging logic only; they are not a real ESXi export/import certification.

## 8. Local development and verification

The Laravel code, Composer configuration, Docker image definition and GitHub Actions workflows are at the repository root. Typical local checks include:

~~~bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan test
~~~

For an actual licensed appliance, use the controlled Docker bootstrap sequence rather than bypassing it with a hand-created production database. Do not run `php artisan key:generate` on an existing customer installation.

CI workflow files under `.github/workflows/` cover application tests, container builds, foundation/phase acceptance, security/dependency checks and web preview validation. Passing automated tests does not by itself certify tax/payroll interpretation, accounting acceptance, security penetration testing, real payment/EFTPOS provider certification, real ESXi import or production-scale performance. Refer to the phase acceptance documents and `docs/PHASE_COMPLETION_AUDIT.md` for remaining evidence gates.

## 9. Configuration and security

- `.env.example` lists variable names; create the real `.env` only on the appliance and protect it with owner-only permissions.
- Keep PostgreSQL and Redis on the private Docker network. Do not publish their ports to untrusted networks.
- Use HTTPS, firewall/VPN, restricted management access, MFA, least privilege, monitoring and encrypted off-host backups.
- Keep APP_KEY, database credentials, central licence secrets, webhook secrets, TLS keys and export credentials outside Git.
- Only the public licence verification key belongs in this repository; the RS256 private signing key belongs only in the central Web platform's protected server environment.
- Use the test-only licence fixture only with `APP_ENV=testing`; never enable test licence mode in a production appliance.
- Keep company data isolated by active company and operating-location membership. Do not treat a branch ID supplied by the browser as authority.
- Approval, posting, security and company administration must remain role-bound. Ordinary user grants must not bypass protected role permissions.
- Backups must be encrypted, independently stored off the ESXi host and restored in an isolated recovery target before they are treated as proven.

## 10. Repository layout guide

The tree below is generated from the recursive Git tree for the inspected feature revision that adds company-defined roles and the module/submodule designer. It contains every tracked file and directory, including the complete Laravel application, migrations, deployment tooling, runbooks, tests and the full retained `web-preview/` mirror. Directory-level responsibilities are described above; individual filenames are preserved in the tree so that no tracked source path is omitted.

| Path | Role |
|---|---|
| `.github/workflows/` | CI, container build, phase acceptance, security and web-preview workflows. |
| `app/Console/` | Artisan installation, licence, provider certification and reminder commands. |
| `app/Contracts/`, `app/Data/` | External provider abstractions and normalized event data. |
| `app/Http/Controllers/` | ERP business request handlers. |
| `app/Http/Middleware/` | Authentication, tenant/branch access, licence, MFA, permission and audit enforcement. |
| `app/Models/` | Eloquent data entities and relationships. |
| `app/Services/` | Domain calculation, posting, integration and licensing services. |
| `app/Support/` | Company authorizer, static permission baseline, company-specific role resolver, executable module/submodule catalogue and ledger support. |
| `app/Http/Controllers/CompanyRoleController.php` | Company-scoped role designer CRUD and audit events. |
| `resources/views/companies/roles.blade.php` | Role naming and nested module/submodule permission editor. |
| `database/migrations/2026_12_10_000074_create_company_roles_table.php` | Per-company role definitions and permission assignments. |
| `tests/Feature/CompanyRoleManagementTest.php` | Role creation, assignment, escalation prevention and protected profile tests. |
| `assets/`, `resources/views/` | Branding and Blade interface. |
| `config/` | Application and provider configuration. |
| `database/migrations/` | Customer-local ERP schema history. |
| `deploy/` | Dockerfile, install/upgrade/export scripts, Nginx/PHP settings, public verification key and deployment tests. |
| `docs/` | ESXi deployment, backup/restore, product boundaries, PNG localisation, phase acceptance, roadmap and security documentation. |
| `routes/web.php` | Complete browser/session route surface and external EFTPOS callbacks. |
| `tests/Feature/`, `tests/Unit/` | Integration/feature and isolated domain tests. |
| `web-preview/` | Retained embedded web compatibility mirror; the separate Web repository remains canonical. |

### Complete tracked file and directory tree

- Repository: `cndrihX/ANERP`
- Branch: `main`
- Commit inspected: `08595ad2a3815155db59986ba034e02b4aed6e1f`
- Inventory: 500 tracked files; 173 directory entries.

~~~text
├── .dockerignore
├── .env.example
├── .github/
│   └── workflows/
│       ├── ci.yml
│       ├── container-build.yml
│       ├── phase-1-foundation.yml
│       ├── security.yml
│       └── web-preview.yml
├── .gitignore
├── app/
│   ├── Console/
│   │   └── Commands/
│   │       ├── ActivateAnERPLicense.php
│   │       ├── AnERPCheckLicense.php
│   │       ├── CertifyEftposProviderAdapter.php
│   │       ├── InstallAnERP.php
│   │       └── SendCustomerOverdueReminders.php
│   ├── Contracts/
│   │   └── EftposProviderAdapter.php
│   ├── Data/
│   │   └── NormalizedEftposEvent.php
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Auth/
│   │   │   │   └── AuthenticatedSessionController.php
│   │   │   ├── CompanyAdministrationController.php
│   │   │   ├── CompanyHelpController.php
│   │   │   ├── CompanyInvitationController.php
│   │   │   ├── CompanyRoleController.php
│   │   │   ├── CompanySelectionController.php
│   │   │   ├── CustomerCreditController.php
│   │   │   ├── CustomerCreditNoteController.php
│   │   │   ├── CustomerDebitNoteController.php
│   │   │   ├── CustomerGstWithholdingCertificateController.php
│   │   │   ├── CustomerPriceListController.php
│   │   │   ├── CustomerReceiptController.php
│   │   │   ├── CustomerRefundController.php
│   │   │   ├── CustomerReminderHistoryController.php
│   │   │   ├── CustomerReminderSettingsController.php
│   │   │   ├── CustomerSalesReturnController.php
│   │   │   ├── CustomerStatementController.php
│   │   │   ├── EftposProviderConnectionController.php
│   │   │   ├── FinanceController.php
│   │   │   ├── ForeignExchangeRateController.php
│   │   │   ├── GstReturnController.php
│   │   │   ├── GstSummaryController.php
│   │   │   ├── HumanResourcesController.php
│   │   │   ├── ImportAssessmentController.php
│   │   │   ├── LicenseRenewalController.php
│   │   │   ├── MfaController.php
│   │   │   ├── PayrollController.php
│   │   │   ├── PosEftposReconciliationController.php
│   │   │   ├── PosEftposReversalController.php
│   │   │   ├── PosEftposSettlementController.php
│   │   │   ├── PosEftposWebhookController.php
│   │   │   ├── PosRefundController.php
│   │   │   ├── PosSessionController.php
│   │   │   ├── ProductController.php
│   │   │   ├── PurchaseOrderController.php
│   │   │   ├── ReportingController.php
│   │   │   ├── SalesDeliveryRunController.php
│   │   │   ├── SalesDispatchController.php
│   │   │   ├── SalesOrderController.php
│   │   │   ├── StockCountController.php
│   │   │   ├── StockMovementController.php
│   │   │   ├── StockTransferReconciliationController.php
│   │   │   ├── SupplierController.php
│   │   │   ├── SupplierCreditNoteController.php
│   │   │   ├── SupplierGstWithholdingController.php
│   │   │   ├── SupplierInvoiceMatchingController.php
│   │   │   ├── SupplierPaymentController.php
│   │   │   ├── SupplierStockReturnController.php
│   │   │   ├── WarehouseBinController.php
│   │   │   ├── WarehouseController.php
│   │   │   └── WarehouseReplenishmentController.php
│   │   └── Middleware/
│   │       ├── AuditCompanyActivity.php
│   │       ├── EnsureCompanyAccess.php
│   │       ├── EnsureCompanyPermission.php
│   │       ├── EnsureLicenseActive.php
│   │       └── EnsureMfaVerified.php
│   ├── Models/
│   │   ├── Account.php
│   │   ├── AttendanceEntry.php
│   │   ├── BankAccount.php
│   │   ├── BankReconciliation.php
│   │   ├── BankTransaction.php
│   │   ├── Branch.php
│   │   ├── Company.php
│   │   ├── Customer.php
│   │   ├── CustomerCreditNote.php
│   │   ├── CustomerInvoice.php
│   │   ├── CustomerInvoiceLine.php
│   │   ├── CustomerReceipt.php
│   │   ├── CustomerReceiptAllocation.php
│   │   ├── CustomerRefund.php
│   │   ├── CustomerSalesReturn.php
│   │   ├── CustomerSalesReturnLine.php
│   │   ├── Employee.php
│   │   ├── JournalEntry.php
│   │   ├── JournalLine.php
│   │   ├── LeaveApplication.php
│   │   ├── LeaveType.php
│   │   ├── PayrollLine.php
│   │   ├── PayrollRun.php
│   │   ├── Product.php
│   │   ├── ProductBarcode.php
│   │   ├── PurchaseOrder.php
│   │   ├── PurchaseOrderLine.php
│   │   ├── SalesDeliveryRun.php
│   │   ├── SalesDeliveryRunStop.php
│   │   ├── SalesDispatch.php
│   │   ├── SalesDispatchLine.php
│   │   ├── SalesDispatchPodAttachment.php
│   │   ├── SalesDispatchVariance.php
│   │   ├── SalesOrder.php
│   │   ├── SalesOrderBinAllocation.php
│   │   ├── SalesOrderLine.php
│   │   ├── StockCount.php
│   │   ├── StockCountLine.php
│   │   ├── StockMovement.php
│   │   ├── StockQuarantineCase.php
│   │   ├── StockTransfer.php
│   │   ├── Supplier.php
│   │   ├── SupplierBill.php
│   │   ├── SupplierCreditNote.php
│   │   ├── SupplierGstRemittance.php
│   │   ├── SupplierGstWithholding.php
│   │   ├── SupplierGstWithholdingNotice.php
│   │   ├── SupplierPayment.php
│   │   ├── SupplierPaymentAllocation.php
│   │   ├── User.php
│   │   ├── Warehouse.php
│   │   └── WarehouseBin.php
│   ├── Providers/
│   │   └── AppServiceProvider.php
│   ├── Services/
│   │   ├── CustomerCreditPolicy.php
│   │   ├── Eftpos/
│   │   │   ├── Adapters/
│   │   │   │   └── ConfigurableHmacJsonAdapter.php
│   │   │   └── EftposProviderAdapterRegistry.php
│   │   ├── InventoryCostingService.php
│   │   ├── InventoryLedgerPoster.php
│   │   ├── LandedCostAllocator.php
│   │   ├── LicenseClient.php
│   │   ├── PayrollLedgerPoster.php
│   │   ├── PngPayrollCalculator.php
│   │   ├── PngProcurementTaxCalculator.php
│   │   ├── ReportingCalculator.php
│   │   ├── Section65AService.php
│   │   └── TotpService.php
│   └── Support/
│       ├── CompanyAuthorizer.php
│       ├── CompanyModuleCatalog.php
│       ├── CompanyPermissionMap.php
│       ├── CompanyRoleService.php
│       └── InventoryLedger.php
├── assets/
│   └── anerplogo.svg
├── config/
│   ├── anerp.php
│   └── eftpos.php
├── database/
│   └── migrations/
│       ├── 2026_11_28_000001_create_anerp_foundation.php
│       ├── 2026_11_28_000002_create_procurement_tables.php
│       ├── 2026_11_28_000003_create_stock_transfers_table.php
│       ├── 2026_11_28_000004_add_notes_to_stock_movements.php
│       ├── 2026_11_28_000005_create_hr_payroll_tables.php
│       ├── 2026_11_28_000006_enable_png_statutory_payroll.php
│       ├── 2026_11_28_000007_add_user_link_to_employees.php
│       ├── 2026_11_28_000007_create_finance_operations_tables.php
│       ├── 2026_11_28_000008_add_payroll_period_uniqueness.php
│       ├── 2026_11_28_000008_make_audit_events_append_only.php
│       ├── 2026_11_28_000009_add_user_mfa_fields.php
│       ├── 2026_11_28_000010_create_company_invitations_table.php
│       ├── 2026_11_28_000011_add_branch_attribution_to_finance.php
│       ├── 2026_11_28_000012_create_payroll_run_journals_table.php
│       ├── 2026_11_28_000013_create_stock_movement_journals_table.php
│       ├── 2026_11_28_000014_create_inventory_valuation_tables.php
│       ├── 2026_11_28_000015_add_cost_value_to_stock_movements.php
│       ├── 2026_11_28_000016_create_stock_count_tables.php
│       ├── 2026_11_28_000017_add_supplier_invoice_matching.php
│       ├── 2026_11_28_000018_create_customer_receipts.php
│       ├── 2026_11_28_000019_add_landed_cost_allocation_basis.php
│       ├── 2026_11_28_000020_create_supplier_payments.php
│       ├── 2026_11_28_000021_create_customer_credit_notes.php
│       ├── 2026_11_28_000022_create_customer_refunds.php
│       ├── 2026_11_28_000023_create_supplier_credit_notes.php
│       ├── 2026_11_28_000024_add_png_gst_accounting_fields.php
│       ├── 2026_11_28_000025_add_product_dimensions.php
│       ├── 2026_11_28_000026_create_sales_order_workflow.php
│       ├── 2026_11_28_000027_create_pos_till_tables.php
│       ├── 2026_11_28_000028_create_supplier_stock_returns.php
│       ├── 2026_11_28_000029_add_import_assessment_fields_to_supplier_bills.php
│       ├── 2026_11_28_000030_add_gst_adjustment_fields_to_customer_credit_notes.php
│       ├── 2026_11_28_000031_add_customer_credit_controls.php
│       ├── 2026_11_28_000031_add_gst_adjustment_fields_to_supplier_credit_notes.php
│       ├── 2026_11_28_000032_create_customer_sales_returns.php
│       ├── 2026_11_28_000033_create_pos_refunds_and_voids.php
│       ├── 2026_11_28_000034_create_section65a_withholding_workflow.php
│       ├── 2026_11_29_000035_create_customer_overdue_reminders.php
│       ├── 2026_11_29_000036_create_sales_dispatches.php
│       ├── 2026_11_29_000037_create_sales_dispatch_pick_scans.php
│       ├── 2026_11_29_000038_create_warehouse_bins_and_bin_movements.php
│       ├── 2026_11_29_000039_add_bin_reference_to_dispatch_pick_scans.php
│       ├── 2026_11_29_000039_create_stock_quarantine_cases_table.php
│       ├── 2026_11_29_000040_create_stock_bin_cycle_counts.php
│       ├── 2026_11_29_000041_create_customer_price_lists.php
│       ├── 2026_11_29_000042_create_foreign_exchange_rates.php
│       ├── 2026_11_29_000043_add_fx_snapshots_to_customer_invoices.php
│       ├── 2026_11_29_000044_add_fx_settlement_snapshots.php
│       ├── 2026_11_29_000045_add_customer_receipt_reversal_and_advance_allocation.php
│       ├── 2026_11_29_000046_create_customer_statement_deliveries.php
│       ├── 2026_11_29_000047_create_customer_debit_notes.php
│       ├── 2026_11_30_000048_create_gst_returns.php
│       ├── 2026_11_30_000049_add_g1_supporting_schedules_to_gst_returns.php
│       ├── 2026_11_30_000050_add_gst_import_deferral_authorisation_to_companies.php
│       ├── 2026_11_30_000051_add_g1_post_section65a_balance.php
│       ├── 2026_11_30_000052_create_customer_gst_withholding_certificates.php
│       ├── 2026_11_30_000053_add_accounting_to_customer_gst_withholding_certificates.php
│       ├── 2026_11_30_000054_create_sales_dispatch_pod_attachments.php
│       ├── 2026_11_30_000055_create_product_barcodes.php
│       ├── 2026_11_30_000056_create_warehouse_replenishment_levels.php
│       ├── 2026_11_30_000057_upgrade_stock_transfers_to_dispatch_receipt.php
│       ├── 2026_11_30_000058_create_bin_replenishment_rules.php
│       ├── 2026_11_30_000059_create_sales_order_bin_allocations.php
│       ├── 2026_11_30_000060_add_sales_dispatch_cancellation.php
│       ├── 2026_12_01_000061_create_sales_dispatch_variances.php
│       ├── 2026_12_01_000062_add_sales_order_line_reference_to_customer_invoice_lines.php
│       ├── 2026_12_01_000063_add_sales_dispatch_id_to_customer_debit_notes.php
│       ├── 2026_12_01_000064_create_sales_delivery_runs.php
│       ├── 2026_12_01_000065_add_delivery_execution_to_run_stops.php
│       ├── 2026_12_01_000066_create_pos_eftpos_settlements.php
│       ├── 2026_12_01_000067_create_fifo_layer_provenance.php
│       ├── 2026_12_01_000067_create_pos_eftpos_provider_events.php
│       ├── 2026_12_01_000068_create_pos_eftpos_reversal_cases.php
│       ├── 2026_12_01_000069_add_adapter_metadata_to_pos_eftpos_provider_events.php
│       ├── 2026_12_01_000070_create_tenant_eftpos_provider_connections.php
│       ├── 2026_12_09_000071_add_branch_id_to_supplier_payments.php
│       ├── 2026_12_09_000072_add_central_ova_license_and_user_permissions.php
│       ├── 2026_12_10_000073_remove_central_branch_license_binding.php
│       └── 2026_12_10_000074_create_company_roles_table.php
├── deploy/
│   ├── bootstrap.sh
│   ├── Dockerfile
│   ├── export-esxi-ova.sh
│   ├── license-public-key.pem
│   ├── nginx/
│   │   └── default.conf
│   ├── php/
│   │   └── zz-anerp.ini
│   ├── tests/
│   │   ├── mock-license-server.py
│   │   └── upgrade-failure-recovery.sh
│   └── upgrade.sh
├── docker-compose.yml
├── docs/
│   ├── eftpos-provider-webhooks.md
│   ├── ESXI_DEPLOYMENT.md
│   ├── OPERATIONS_BACKUP_RESTORE.md
│   ├── PHASE_1_ACCEPTANCE.md
│   ├── PHASE_10_SALES_RECEIVABLES.md
│   ├── PHASE_2_ACCEPTANCE.md
│   ├── PHASE_2_AUTH_TENANCY.md
│   ├── PHASE_3_ACCEPTANCE.md
│   ├── PHASE_3_INVENTORY_PROCUREMENT.md
│   ├── PHASE_4_HR_PAYROLL.md
│   ├── PHASE_5_FINANCE_ACCOUNTING.md
│   ├── PHASE_6_REPORTING_ANALYTICS.md
│   ├── PHASE_7_COMPANY_ADMINISTRATION.md
│   ├── PHASE_7_INVENTORY_LEDGER_INTEGRATION.md
│   ├── PHASE_7_PAYROLL_LEDGER_INTEGRATION.md
│   ├── PHASE_7_PRODUCTION_READINESS.md
│   ├── PHASE_8_INVENTORY_VALUATION.md
│   ├── PHASE_9_PROCUREMENT_CONTROLS.md
│   ├── PHASE_COMPLETION_AUDIT.md
│   ├── PNG_LOCALISATION.md
│   ├── PNG_PAYROLL_STATUTORY_RULES.md
│   ├── PNG_SECTION_65A.md
│   ├── PRODUCT_DEPLOYMENT_BOUNDARIES.md
│   ├── ROADMAP.md
│   ├── SECURITY_BASELINE.md
│   └── WEB_PREVIEW.md
├── LICENSE
├── README.md
├── resources/
│   └── views/
│       ├── auth/
│       │   └── login.blade.php
│       ├── companies/
│       │   ├── accept-invitation.blade.php
│       │   ├── administration.blade.php
│       │   ├── audit.blade.php
│       │   ├── roles.blade.php
│       │   └── select.blade.php
│       ├── dashboard.blade.php
│       ├── finance/
│       │   ├── credit-notes/
│       │   │   └── index.blade.php
│       │   ├── customer-credit.blade.php
│       │   ├── customer-reminders/
│       │   │   └── index.blade.php
│       │   ├── customer-statements/
│       │   │   └── history.blade.php
│       │   ├── debit-notes/
│       │   │   └── index.blade.php
│       │   ├── eftpos-reconciliation/
│       │   │   └── index.blade.php
│       │   ├── fx-rates/
│       │   │   └── index.blade.php
│       │   ├── gst-returns/
│       │   │   └── index.blade.php
│       │   ├── gst-summary/
│       │   │   └── index.blade.php
│       │   ├── gst-withholding/
│       │   │   └── index.blade.php
│       │   ├── index.blade.php
│       │   ├── payments/
│       │   │   └── index.blade.php
│       │   ├── receipts/
│       │   │   └── index.blade.php
│       │   ├── refunds/
│       │   │   └── index.blade.php
│       │   ├── section65a/
│       │   │   └── index.blade.php
│       │   └── supplier-credit-notes/
│       │       └── index.blade.php
│       ├── help/
│       │   └── index.blade.php
│       ├── hr/
│       │   └── index.blade.php
│       ├── inventory/
│       │   ├── bins/
│       │   │   └── index.blade.php
│       │   ├── counts/
│       │   │   └── index.blade.php
│       │   ├── movements/
│       │   │   └── index.blade.php
│       │   ├── products/
│       │   │   └── index.blade.php
│       │   ├── replenishment/
│       │   │   └── index.blade.php
│       │   ├── transfers/
│       │   │   └── reconciliation.blade.php
│       │   └── warehouses/
│       │       └── index.blade.php
│       ├── license/
│       │   └── renewal.blade.php
│       ├── mfa/
│       │   ├── challenge.blade.php
│       │   └── settings.blade.php
│       ├── payroll/
│       │   ├── index.blade.php
│       │   └── payslip.blade.php
│       ├── procurement/
│       │   ├── import-assessments/
│       │   │   └── index.blade.php
│       │   ├── matching/
│       │   │   └── index.blade.php
│       │   ├── orders/
│       │   │   └── index.blade.php
│       │   ├── stock-returns/
│       │   │   └── index.blade.php
│       │   └── suppliers/
│       │       └── index.blade.php
│       ├── reports/
│       │   └── index.blade.php
│       ├── sales/
│       │   ├── delivery-runs/
│       │   │   ├── index.blade.php
│       │   │   └── sheet.blade.php
│       │   ├── orders/
│       │   │   └── index.blade.php
│       │   ├── pos/
│       │   │   └── index.blade.php
│       │   ├── price-lists/
│       │   │   └── index.blade.php
│       │   └── returns/
│       │       └── index.blade.php
│       └── settings/
│           └── eftpos-providers/
│               └── index.blade.php
├── routes/
│   └── web.php
├── tests/
│   ├── Feature/
│   │   ├── BranchAccessIsolationTest.php
│   │   ├── BranchAccountingIsolationTest.php
│   │   ├── CompanyAdministrationTest.php
│   │   ├── CompanyIsolationTest.php
│   │   ├── CompanyRoleManagementTest.php
│   │   ├── CustomerCreditNoteTest.php
│   │   ├── CustomerCreditPolicyTest.php
│   │   ├── CustomerDebitNoteTest.php
│   │   ├── CustomerOverdueReminderTest.php
│   │   ├── CustomerReceiptTest.php
│   │   ├── CustomerRefundTest.php
│   │   ├── CustomerSalesReturnTest.php
│   │   ├── CustomerStatementTest.php
│   │   ├── EftposProviderCertificationTest.php
│   │   ├── ExampleTest.php
│   │   ├── FinanceAccessAndJournalTest.php
│   │   ├── ForeignCurrencyInvoiceTest.php
│   │   ├── ForeignExchangeRateTest.php
│   │   ├── GstReturnTest.php
│   │   ├── ImportAssessmentTest.php
│   │   ├── InventoryCostingTest.php
│   │   ├── InventoryLedgerPostingTest.php
│   │   ├── InventoryValuationPolicyTest.php
│   │   ├── MfaEnrollmentTest.php
│   │   ├── PayrollAccessAndPeriodTest.php
│   │   ├── PayrollLedgerPostingTest.php
│   │   ├── PngGstAccountingTest.php
│   │   ├── PosRefundVoidTest.php
│   │   ├── PosSessionTest.php
│   │   ├── ReportAccessTest.php
│   │   ├── SalesOrderWorkflowTest.php
│   │   ├── Section65AWithholdingTest.php
│   │   ├── SensitiveTenantIsolationTest.php
│   │   ├── StockCountApprovalTest.php
│   │   ├── SupplierCreditNoteTest.php
│   │   ├── SupplierInvoiceMatchingTest.php
│   │   ├── SupplierPaymentTest.php
│   │   ├── SupplierStockReturnTest.php
│   │   ├── WarehouseBinWorkflowTest.php
│   │   └── WarehouseTransferDispatchReceiptTest.php
│   └── Unit/
│       ├── CompanyPermissionMapTest.php
│       ├── EftposProviderAdapterTest.php
│       ├── PngPayrollCalculatorTest.php
│       ├── PngProcurementTaxCalculatorTest.php
│       ├── ReportingCalculatorTest.php
│       └── TotpServiceTest.php
└── web-preview/
    ├── .env.example
    ├── app/
    │   ├── about/
    │   │   └── page.tsx
    │   ├── api/
    │   │   ├── auth/
    │   │   │   └── [...nextauth]/
    │   │   │       └── route.ts
    │   │   ├── demo/
    │   │   │   └── access-request/
    │   │   │       └── route.ts
    │   │   ├── health/
    │   │   │   └── route.ts
    │   │   ├── integrations/
    │   │   │   └── v1/
    │   │   │       └── installations/
    │   │   │           └── route.ts
    │   │   ├── licensing/
    │   │   │   ├── activate/
    │   │   │   │   └── route.ts
    │   │   │   ├── plans/
    │   │   │   │   └── route.ts
    │   │   │   ├── terms/
    │   │   │   │   └── route.ts
    │   │   │   └── validate/
    │   │   │       └── route.ts
    │   │   ├── platform/
    │   │   │   ├── bootstrap/
    │   │   │   │   └── route.ts
    │   │   │   ├── companies/
    │   │   │   │   └── route.ts
    │   │   │   ├── evaluation-requests/
    │   │   │   │   ├── [id]/
    │   │   │   │   │   └── route.ts
    │   │   │   │   └── route.ts
    │   │   │   ├── license-requests/
    │   │   │   │   ├── [id]/
    │   │   │   │   │   └── route.ts
    │   │   │   │   └── route.ts
    │   │   │   ├── licenses/
    │   │   │   │   ├── [id]/
    │   │   │   │   │   └── route.ts
    │   │   │   │   └── route.ts
    │   │   │   ├── payments/
    │   │   │   │   ├── [id]/
    │   │   │   │   │   ├── receipt/
    │   │   │   │   │   │   └── route.ts
    │   │   │   │   │   └── route.ts
    │   │   │   │   └── route.ts
    │   │   │   ├── plans/
    │   │   │   │   └── route.ts
    │   │   │   ├── settings/
    │   │   │   │   ├── api-keys/
    │   │   │   │   │   ├── [id]/
    │   │   │   │   │   │   └── route.ts
    │   │   │   │   │   └── route.ts
    │   │   │   │   ├── route.ts
    │   │   │   │   └── test-email/
    │   │   │   │       └── route.ts
    │   │   │   ├── support/
    │   │   │   │   ├── agents/
    │   │   │   │   │   └── route.ts
    │   │   │   │   └── settings/
    │   │   │   │       └── route.ts
    │   │   │   └── team/
    │   │   │       ├── [id]/
    │   │   │       │   └── route.ts
    │   │   │       └── route.ts
    │   │   ├── portal/
    │   │   │   ├── checkout/
    │   │   │   │   ├── paypal/
    │   │   │   │   │   └── capture/
    │   │   │   │   │       └── route.ts
    │   │   │   │   └── route.ts
    │   │   │   ├── license-requests/
    │   │   │   │   └── route.ts
    │   │   │   ├── licenses/
    │   │   │   │   ├── [id]/
    │   │   │   │   │   └── key/
    │   │   │   │   │       └── route.ts
    │   │   │   │   └── route.ts
    │   │   │   ├── overview/
    │   │   │   │   └── route.ts
    │   │   │   └── payments/
    │   │   │       ├── receipt/
    │   │   │       │   └── route.ts
    │   │   │       └── route.ts
    │   │   ├── public/
    │   │   │   ├── overview/
    │   │   │   │   └── route.ts
    │   │   │   └── runtime-settings/
    │   │   │       └── route.ts
    │   │   ├── security/
    │   │   │   └── turnstile/
    │   │   │       └── verify/
    │   │   │           └── route.ts
    │   │   ├── support/
    │   │   │   └── tickets/
    │   │   │       ├── [id]/
    │   │   │       │   ├── messages/
    │   │   │       │   │   └── route.ts
    │   │   │       │   ├── route.ts
    │   │   │       │   └── time/
    │   │   │       │       └── route.ts
    │   │   │       └── route.ts
    │   │   ├── traffic/
    │   │   │   └── route.ts
    │   │   └── webhooks/
    │   │       ├── paypal/
    │   │       │   └── route.ts
    │   │       └── stripe/
    │   │           └── route.ts
    │   ├── auth/
    │   │   └── redirect/
    │   │       └── page.tsx
    │   ├── dashboard/
    │   │   ├── [section]/
    │   │   │   ├── loading.tsx
    │   │   │   └── page.tsx
    │   │   ├── access/
    │   │   │   ├── loading.tsx
    │   │   │   └── page.tsx
    │   │   ├── layout.tsx
    │   │   ├── loading.tsx
    │   │   └── page.tsx
    │   ├── demo/
    │   │   ├── request-access/
    │   │   │   └── page.tsx
    │   │   └── signin/
    │   │       └── page.tsx
    │   ├── globals.css
    │   ├── icon.svg
    │   ├── layout.tsx
    │   ├── page.tsx
    │   ├── platform/
    │   │   ├── companies/
    │   │   │   └── page.tsx
    │   │   ├── evaluation/
    │   │   │   └── page.tsx
    │   │   ├── layout.tsx
    │   │   ├── licenses/
    │   │   │   └── page.tsx
    │   │   ├── page.tsx
    │   │   ├── payments/
    │   │   │   └── page.tsx
    │   │   ├── plans/
    │   │   │   └── page.tsx
    │   │   ├── settings/
    │   │   │   └── page.tsx
    │   │   ├── support/
    │   │   │   └── page.tsx
    │   │   └── team/
    │   │       └── page.tsx
    │   ├── platform-bootstrap/
    │   │   └── page.tsx
    │   ├── platform-login/
    │   │   └── page.tsx
    │   ├── portal/
    │   │   ├── page.tsx
    │   │   ├── request-license/
    │   │   │   └── page.tsx
    │   │   └── signin/
    │   │       └── page.tsx
    │   ├── request-access/
    │   │   └── page.tsx
    │   ├── robots.ts
    │   ├── signin/
    │   │   └── page.tsx
    │   └── sitemap.ts
    ├── auth.ts
    ├── components/
    │   ├── CapabilityCarousel.tsx
    │   ├── CompanyAdminPanel.tsx
    │   ├── DashboardCharts.tsx
    │   ├── DashboardLoading.tsx
    │   ├── DashboardShell.tsx
    │   ├── DemoAccessRequestForm.tsx
    │   ├── DemoModuleView.tsx
    │   ├── DeveloperBanner.tsx
    │   ├── EvaluationAccessPanel.tsx
    │   ├── LicenseAdminPanel.tsx
    │   ├── LicensePlans.tsx
    │   ├── LiveHeroPreview.tsx
    │   ├── LiveOverview.tsx
    │   ├── PaymentReviewPanel.tsx
    │   ├── PlanAdminPanel.tsx
    │   ├── PlatformBootstrapForm.tsx
    │   ├── PlatformHome.tsx
    │   ├── PlatformSettingsPanel.tsx
    │   ├── PlatformShell.tsx
    │   ├── PlatformTeamPanel.tsx
    │   ├── PortalDashboard.tsx
    │   ├── PortalLicenseRequest.tsx
    │   ├── RuntimeSiteBanner.tsx
    │   ├── SignInForm.tsx
    │   ├── SignInPageShell.tsx
    │   ├── SupportAdminPanel.tsx
    │   ├── TrafficOverview.tsx
    │   ├── TurnstileWidget.tsx
    │   └── VisitorTracker.tsx
    ├── lib/
    │   ├── access-control.ts
    │   ├── dashboard-data.ts
    │   ├── db.ts
    │   ├── format.ts
    │   ├── licensing.ts
    │   ├── ova-control-policy.ts
    │   ├── password.ts
    │   ├── payments.ts
    │   ├── platform-api-keys.ts
    │   ├── platform-auth.ts
    │   ├── platform-crypto.ts
    │   ├── platform-mail.ts
    │   ├── platform-settings.ts
    │   └── turnstile.ts
    ├── next.config.ts
    ├── package.json
    ├── postcss.config.mjs
    ├── public/
    │   ├── anerplogo.svg
    │   └── platform-previews/
    │       ├── finance-light.svg
    │       ├── inventory-light.svg
    │       ├── people-light.svg
    │       ├── procurement-light.svg
    │       └── sales-light.svg
    ├── README.md
    ├── sql/
    │   └── migrations/
    │       ├── 2026_12_09_000001_create_website_traffic_events.sql
    │       ├── 2026_12_09_000003_company_wide_licensing.sql
    │       └── 2026_12_09_000004_company_license_requests_and_unscoped_licensing.sql
    ├── tailwind.config.ts
    ├── tsconfig.json
    └── types/
        └── next-auth.d.ts
~~~

## 11. Release checklist and canonical ownership

Before a production OVA release, verify the target ESXi export/import, boot/hardware/network compatibility, signed entitlement activation/refresh, local database persistence, company and branch isolation, MFA recovery, role/approval boundaries, accounting and inventory posting, PNG payroll/GST/statutory interpretation, EFTPOS provider certification, monitoring, encrypted off-host backup and a witnessed restore/rollback drill. Document RPO/RTO and business acceptance; do not claim them until measured.

The `web-preview/` directory is a retained compatibility mirror, not the production Web Platform deployment root. Changes to online onboarding, licensing, payments, support and portal features belong first in [cndrihX/ANERP-WEB](https://github.com/cndrihX/ANERP-WEB). The canonical production ERP, local data schema and OVA packaging process belong here in [cndrihX/ANERP](https://github.com/cndrihX/ANERP).

The first local Company Admin is created during the licensed bootstrap. There is no shared default local administrator credential. Store customer credentials and invitation material in an approved password manager; do not publish passwords, activation secrets or private keys in README files.

## 12. Staff accounts, HR employee records and route access

Staff identity and HR employment data are intentionally separate:

1. A Company Owner or delegated Company Administrator invites each staff member from **Company access** and must choose a **System access role** before sending the invitation. The selected role is written to the company membership when the invitation is accepted.
2. The role's registered permissions decide which module and submodule navigation items are visible and which server routes pass authorization. Examples include **HR Staff**, **HR Manager**, **HR HOD**, **Payroll Manager** and **Payroll HOD**. A role change in Company Administration changes the member's effective access; it is not inferred from a department or job title.
3. HR then creates the employee's employment record and links it to the existing active company login. The HR form displays the linked account's current access role. Linking an employee record does not assign, elevate or replace that role.
4. An employee record without a linked active company login is employment/payroll data only and has no ERP sign-in or module access. Create/invite the login first when the employee needs to use ANERP.

The Company Administration role designer controls grants from the registered module/submodule permission catalogue. Custom OVA roles remain tenant-local. A new software module or route still requires implementation and registration in the OVA codebase before it can be granted.

The web test dashboard is a separate, **read-only** synthetic environment. It displays the baseline role hierarchy and route availability for its demo session; it cannot create staff, assign roles, access customer OVA memberships or synchronise tenant-specific custom roles.


## Mobile barcode scanner API (OVA)

The OVA exposes a device-oriented scanner API for the future Android stocktake application. A Company Administrator with the `inventory.barcode.manage` permission first enables **Barcode scanning** and **Mobile stocktake** under Company System Settings, then issues a device credential for a named device and a specific warehouse. The plain token is returned once; only its SHA-256 hash is stored. Tokens expire after 90 days, can be revoked, and every request rechecks the user's active company membership, current role permission, membership expiry and branch scope.

- `GET /api/v1/scanner/devices` (authenticated company user): list registered devices and revocation/expiry status.\n- `POST /api/v1/scanner/devices` (authenticated company user): issue a device token. JSON body: `{"name":"Lae Stocktake Tablet 01","warehouse_id":1}`.
- `DELETE /api/v1/scanner/devices/{device}` (authenticated company user): revoke a device token.
- `GET /api/v1/scanner/barcodes/{barcode}` (Bearer token): look up a company-owned active product barcode.
- `POST /api/v1/scanner/stock-counts/{stockCount}/scans` (Bearer token): record a barcode quantity against a draft stock count in the device's assigned warehouse. Supply `barcode`, `quantity` and a client-generated `idempotency_key`.

Scan events are retained with device, user, product, count, barcode, quantity and timestamp references. The scan updates the draft stock-count line only; it does not post inventory adjustments. Existing stock-count submission and independent approval/posting remain mandatory. A device cannot scan into another company or warehouse. Apply migration `2026_12_12_000092_create_scanner_device_tokens_and_scan_events.php` before issuing device tokens.

The Android client foundation is now under active development in cndrihX/ANERP-Android. The current Android evaluation profile targets a separate WEB mobile bearer API; it does not yet enrol into or authenticate against this OVA API. Before purchased-company rollout, implement the OVA login/session-to-device-enrolment handshake, warehouse selection, encrypted token storage/rotation, offline queue encryption and retry, explicit stocktake start/close workflows, device loss handling, OVA database integration tests and real-device barcode scanning/recovery acceptance. The ANERP-WEB scanner endpoint is a separate synthetic test sandbox and never calls this OVA API.

## Current delivery ledger (checked 12 December 2026, 16:10 PNG time)

Read this README before every OVA work session. Update this ledger in the same commit whenever implementation or verification changes. Source implementation, automated tests, applied migrations, appliance packaging and independent acceptance are separate gates.

### Completed in source
- [x] Scanner device-token and scan-event schema migration 2026_12_12_000092.
- [x] Company-scoped device list, issue and revoke endpoints.
- [x] One-time random bearer token with SHA-256 hash storage, expiry and revocation.
- [x] Bearer-token barcode lookup and draft stock-count scan endpoint.
- [x] Per-request active company, membership, permission, expiry, branch and warehouse checks.
- [x] Scan events carry device/user/product/count references and idempotency key.
- [x] Scanner API documentation and WEB/Android integration boundary documented above.

### Outstanding — OVA scanner production integration
- [x] Android purchased-client enrolment uses a one-time device bearer token issued from the authenticated Company Administration device page; the ordinary company password is not sent to the mobile scanner. The device token is stored in Android encrypted preferences.
- [x] Added Company Administration scanner-device page with issue, list and revoke controls, warehouse assignment and one-time token display. Browser acceptance and explicit token replacement/rotation workflow remain open.
- [ ] Run the OVA Laravel migrations, including 2026_12_12_000092, against the CI PostgreSQL test database and verify the new schema/indexes/FKs through the added migration feature test. The current CI run failed before any steps executed, so this verification is not yet evidenced.
- [x] Added Laravel feature tests for migration schema, one-time token issue/hash/revocation, expired-token rejection, tenant/warehouse isolation, idempotent duplicate scans and the independent stock-count approval/posting boundary. Tests are committed but still require a successful CI execution.
- [x] Added a feature test proving scanner scans update a draft line without creating stock movements, duplicate idempotency keys do not increment the count twice, the creator cannot approve their own count, and a separate approver posts the variance. Execution remains pending.
- [ ] Verify branch and warehouse assignment rules against actual company membership schema and multi-branch deployments.
- [x] Android source calls OVA barcode lookup and draft stock-count scan routes, stores OVA device credentials separately in encrypted preferences and queues offline OVA scans for idempotent replay. End-to-end acceptance, token replacement and lost-device recovery remain open.
- [ ] Complete appliance-to-Android end-to-end acceptance after the Android APK builds successfully.

### Outstanding — ERP engineering and verification
- [ ] Run full Laravel unit and feature suites on supported PHP/database versions; resolve all genuine failures.
- [ ] Run route/config/cache/migration checks and validate clean install plus upgrade from the supported prior release.
- [ ] Complete granular CRUD permission matrix tests, including custom roles and cross-module grants; ensure department assignment does not implicitly grant module permissions.
- [ ] Complete separate Audit module/submodule scoping and prove actor, role, action, before/after and source attribution across Eloquent, raw SQL, query-builder and FK-less relationships.
- [ ] Review tenant/branch isolation and approval separation for all sensitive finance, payroll, HR, sales, procurement and inventory writes.
- [ ] Complete security review, dependency scanning, independent penetration test and remediation.

### Outstanding — external and operational acceptance (cannot be closed by source commits)
- [ ] Export/import/boot the actual OVA on a real VMware ESXi host; validate virtual hardware, networking, storage and entitlement activation.
- [ ] Perform a witnessed encrypted backup, restore and disaster-recovery drill; measure and document RPO/RTO, monitoring, alerting and rollback.
- [ ] Obtain independent Papua New Guinea statutory review of payroll, GST, withholding and IRC/ITAS filing readiness.
- [ ] Complete live EFTPOS acquirer certification and real SMTP/SMS delivery acceptance.
- [ ] Complete formal customer UAT and sign-off against agreed business scenarios.
- [ ] Complete production deployment and upgrade/rollback rehearsal on the target appliance.

### Verification record
- Latest OVA CI run checked: 48942146584 — failed before any job step ran (empty step list; no PHP test or build diagnostics produced). A new scanner feature test is committed at `tests/Feature/ScannerDeviceApiTest.php`; successful PostgreSQL migration and feature-test execution are still unverified.
- Scanner migration/controller/routes and scanner-specific Laravel feature tests are committed. The CI workflow provisions an ephemeral PostgreSQL 17 test database and runs the Laravel migrations before tests, but the latest run never reached those steps. No successful test-database migration or appliance acceptance is claimed.
- Previous ESXi mock checks do not satisfy real hypervisor export/import/boot and recovery acceptance.
- External statutory, payment-provider, messaging, penetration-test and customer sign-off gates remain open until evidence is attached.


## Visual Organization Architecture — Phase 2 implementation status

The visual organization architecture remains isolated on `feat/visual-org-auto-provisioning` in draft PR #17. The compiler now has an initial RBAC and employee-assignment stage; this is not yet approval-workflow or monetary-limit integration.

### Implemented in this stage

- Compiler ordering provisions branches and warehouses before departments and resolves department/sub-department parents by graph depth, so child nodes do not depend on JSON node order.
- Warehouse, department and cost-centre branch references are checked against the active company. Parent department references are also company-scoped.
- Role nodes create or update tenant-local custom role definitions. Built-in/system role definitions cannot be rewritten through the graph.
- Role delegation is checked through `CompanyRoleService::canDelegateRole()`; role permissions must be registered in `CompanyPermissionMap` and cannot exceed the publishing user's effective permission set.
- Employee-to-department `ASSIGNED_TO` edges write primary and secondary records to `employee_org_assignments`. Only one primary department may be assigned per employee in a publish operation.
- Employee-to-role edges update the employee's existing linked user membership in `company_user`; branch scope is validated and cannot be widened or changed by a non-owner/non-admin publisher.
- User-node permission overrides write to `company_user_permissions` only when the permission is known and `CompanyPermissionMap::isUserGrantable()` allows it. Protected approval, posting, audit and administration permissions remain unavailable as user overrides.
- Added feature tests for out-of-order department parents, primary/secondary assignments, tenant-local role/member compilation, non-delegable role rejection, protected user overrides, and foreign-company branch references.

### Remaining before moving to approval integration

- Run the Laravel feature suite and migration against the repository's supported PostgreSQL test environment. No successful test execution is claimed in this update.
- Review branch-scoping behavior for all real membership and HR assignment flows with customer-like fixtures.
- Add explicit employee/user assignment conflict and membership deactivation tests.
- Approval-route compilation, transaction-time monetary-limit enforcement, finance-account validation, version restore and complete publication rollback/cross-company integration coverage remain outstanding.

### CI diagnostic status

No workflow or PHP/Laravel version changes have been made. Recent CI, foundation, container and security runs for this branch continue to fail before any steps execute; GitHub returns empty step arrays for the jobs. The failure cause therefore remains an Actions runner/job-start diagnostics blocker, not a confirmed source-code or migration failure. Keep PR #17 in draft and do not merge or apply migration `000093` to a production OVA until the checks execute and pass.
