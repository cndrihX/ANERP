<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

HEAD
The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
HEAD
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

## Current delivery ledger (checked 15 December 2026, PNG time)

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
- Latest ANERP main commit checked: `9051356b61ce328effaefde5622614fc6bca2908` — organization graph reference validation now checks that a supported reference table and its company-scope column exist before querying it. Missing/unavailable reference tables fail closed instead of aborting graph validation.
- Latest ANERP CI run `49414429191` — **success** for commit `9051356`; Phase 2 migration/workflow tests, reporting/tenant-isolation tests and deployment-image build all passed.
- Latest ANERP Security Checks run `49414429230` — **success**; container vulnerability scan, secret scanning and PHP dependency audit passed. Latest container build run `49414429252` — **success**.
- Full local Laravel suite against PostgreSQL 18.7 — **355 passed, 2 skipped, 2,907 assertions**. Targeted organization escalation, transfer-route, inventory-ledger and payroll-ledger tests also passed (11 tests, 56 assertions). The modified validator's six tests passed after the missing-table guard was added.
- Oracle runtime preparation was not triggered for commit `9051356`; its workflow is separately gated. No Oracle deployment or live appliance boot is claimed from these checks.
- Previous ESXi mock checks do not satisfy real hypervisor export/import/boot and recovery acceptance.
- External statutory, payment-provider, messaging, penetration-test and customer sign-off gates remain open until evidence is attached.

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
3c2b10b (Fix remaining test suite issues and database/session/scanner bugs)
main

### Visual Organization Architecture (Phase 2)
- Implemented `APPROVAL_ROUTE` graph validation/compilation, transactional `company_org_approval_limits` enforcement before approval replay, and `reverseDiff()` / `restoreVersion()` snapshot restoration with audit logging.


## Oracle Cloud deployment helper

The restricted Oracle Cloud deployment account and its GitHub Actions connectivity preflight are documented in [Oracle Cloud deployment account preflight](docs/ORACLE_CLOUD_DEPLOYMENT.md). The manual workflow `.github/workflows/oracle-deploy-preflight.yml` verifies the dedicated `anerp-deploy` identity and write access to `/opt/anerp/releases`; it does not deploy or start the ERP. The approximately 1 GiB Oracle VM remains a lightweight automation target, not a full ANERP runtime or ESXi host.

The manual [Oracle release delivery and control workflow](.github/workflows/oracle-release-delivery.yml) can package a selected Git ref, transfer and checksum-verify an immutable release under `/opt/anerp/releases`, and separately activate or roll back release symlinks. These pointer operations do not start application services or databases. See [Oracle deployment instructions](docs/ORACLE_CLOUD_DEPLOYMENT.md).


The separate [Oracle administrator read-only Docker audit](.github/workflows/oracle-admin-docker-audit.yml) uses the existing administrator SSH secrets to inspect container metadata only. It does not grant sudo access to `anerp-deploy` or change containers or services.


The manual [Oracle final staging inventory and hardening review](.github/workflows/oracle-final-staging-review.yml) provides a read-only administrator audit of Docker metadata and port bindings, Docker networks, firewalld, listening sockets, SELinux, selected SSH daemon settings and host resources. It does not change host or application state; OCI network security lists/NSGs remain a separate console-side review.


The manual [Oracle controlled host hardening workflow](.github/workflows/oracle-controlled-hardening.yml) provides read-only audit by default and explicit, backup-first hardening options with an automatic rollback timer and a manual restore operation. Its RPC/NFS audit includes systemd dependency graphs and unit properties, mount/export configuration, and rpc-statd-notify journal evidence; an active NFS target alone is not proof of an actual NFS mount. The apply guard now blocks actual or configured NFS mounts/exports and active NFS server or locking services, while allowing the generic client target and a completed notification oneshot.

The manual [Oracle post-hardening verification workflow](.github/workflows/oracle-post-hardening-verification.yml) independently checks the resulting Oracle firewall, SSH policy, rpcbind state, SELinux mode and listening sockets without changing the host. See [post-hardening verification instructions](docs/ORACLE_POST_HARDENING_VERIFICATION.md).

The Oracle post-hardening verification workflow also inventories IPv4/IPv6 TCP and UDP listeners using `ss` plus `/proc/net` fallback. Its documentation includes the manual [OCI ingress acceptance checklist](docs/ORACLE_POST_HARDENING_VERIFICATION.md#oci-cloud-ingress--manual-console-evidence-required); cloud rules are not claimed verified until reviewed in the OCI Console.

The manual [Oracle listener exposure audit](.github/workflows/oracle-listener-exposure-audit.yml) records interface addresses, default routes and exact IPv4/IPv6 TCP/UDP bind addresses from `ss` and `/proc/net` without changing host state. Compare its result with every attached OCI Network Security Group and subnet Security List using the [listener and OCI ingress acceptance checklist](docs/ORACLE_POST_HARDENING_VERIFICATION.md#oci-cloud-ingress-comparison).


## Oracle staging runtime verification — 15 December 2026

This is the latest host-preparation record and supersedes earlier statements that the replacement Oracle runtime was still awaiting preparation.

- [x] Exact source commit `7de549f5db1c93d45be26a3b2371772a1a8f675d` passed Phase 2 SQLite tests, PostgreSQL RLS/tenant-isolation tests, secret scanning, PHP dependency audit, container vulnerability scanning and both deployment build checks.
- [x] GitHub Actions Oracle runtime-preparation run `49452718556` completed successfully. Immutable release `7de549f5db1c` was installed.
- [x] Oracle PostgreSQL 17 authenticated health check and Redis health check passed.
- [x] SELinux remained Enforcing; persistent container mounts were labelled.
- [x] PostgreSQL backup checksum verification and isolated restore smoke test passed. The initial database dump was 826 bytes because no ANERP schema/customer data has been provisioned yet.
- [x] Daily local PostgreSQL backup timer enabled; both `anerp-app` and `anerp-web` images built.
- [x] Protected `/opt/anerp/.env` verified as `root:root`, mode `0600`; staging issuer URL, key ID and public-key path verified in effective Compose configuration.
- [x] Provision the Vercel Preview automation-bypass credential to the protected Oracle environment. Sync run `49455640693` reported `CONFIGURED`; `/opt/anerp/.env` remained `root:root` mode `0600`, and the staging issuer settings were verified in Compose.
- [x] Oracle-origin protected HTTPS smoke test passed: `/demo/signin` and `/api/licensing/terms` both returned HTTP 200 with TLS verification enabled. Runs `49457744272` and `49457804288` verified all three required terms documents. The active document versions are EULA `2026-12-15`, Service Terms `2026-12-15`, and Privacy Policy `2026-12-09`.
- [ ] The platform Super Admin must issue a staging-only licence for the active `ANERP QA Test Company` through `/platform/licenses`, then keep its one-time key in the authorised installer's secure possession. The three active plans currently have no configured prices; do not treat the QA subscription as a customer sale.
- [ ] The authorised company representative/installer must accept the currently published EULA, Service Terms and Privacy Policy during first activation. Do not fabricate acceptance.
- [ ] After those gates pass, run the production migrations and perform the first application/web boot and smoke tests.
- [ ] Configure an independent mounted/off-host encrypted backup destination and verify recovery. Current verified backup is on the Oracle boot volume only.

The runtime-preparation workflow deliberately left application services stopped. It did not run database migrations, create company/admin records, activate a licence, accept legal terms, or change public ingress/TLS. This is a prepared staging host, not a first-boot or production-readiness claim.

The immutable OVA release for commit `ee6956e15b3d5b12cbd5d745a88d9cda0f0eba01`
was installed at `/opt/anerp/releases/ee6956e15b3d` by Oracle delivery
run `49457804171`. Archive SHA-256:
`47f01831b80085ac4936e6ce9bf107ada20a2c11064158204573f46a59c4af80`.
The shared `/opt/anerp/.env` link and its root-only permissions were verified.
The workflow explicitly reported `ACTIVATION=NOT_CHANGED`; the new release
was staged but not made current, and no services were started.


### Secure staging bypass-secret handoff and HTTPS test — completed

The repository Actions secret `ANERP_LICENSE_PROTECTION_BYPASS_SECRET` is
provisioned on Oracle through the pinned SSH standard-input handoff. Sync run
`49455640693` and repeat verification run `49457804288` reported
`CONFIGURED`; the protected `/opt/anerp/.env` remained `root:root` mode
`0600`, a pre-change backup was created, and Compose verified the staging
issuer values. The secret was never committed or printed.

Oracle-origin connectivity check `49457744272` passed. It verified:
- Protected Preview `/demo/signin`: HTTP 200 and valid HTML.
- Protected Preview `/api/licensing/terms`: HTTP 200 over TLS with certificate validation.
- All three required documents are published: EULA `2026-12-15`, Service Terms
  `2026-12-15`, Privacy Policy `2026-12-09`.

The Vercel Preview deployment remains SSO-protected. No production URL or
production signing key was used.

**Remaining first-boot gates:** issue the QA-only company licence through the
authenticated Platform Super Admin page `/platform/licenses`; have the
authorised installer accept each current legal document during activation;
then complete the approved migration/startup and smoke-test sequence. No
licence has been issued, no terms have been accepted, and application services
remain stopped. Off-host encrypted backup recovery and a real ESXi import/boot
remain separate checks.
