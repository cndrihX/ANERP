# ANERP vs Pronto Xi — capability comparison and product roadmap

**Purpose:** use published Pronto Xi capabilities as a competitive benchmark, identify what ANERP already has in source, and prioritise features that would make ANERP easier to learn and faster to operate.

**Evidence rule:** “Present in source” means code/routes/models/services or documented module wiring exist in this repository. It does not mean every workflow passed end-to-end QA, the OVA was booted on ESXi, or the feature is accepted for production. “Partial / not verified” must not be marketed as complete.

## 1. Benchmark context

Pronto Xi is a modular ERP and analytics platform. Its published application set spans finance, distribution, supply chain, warehousing, payroll/resources, manufacturing, asset/facility management, projects/service, retail/CRM and business intelligence. Its exact customer scope depends on the modules and services licensed and implemented; a capability listed on a vendor page is not automatically included in every customer deployment. Pronto also publishes a Foundation layer for configurable tasks, event-based alerts, notification methods, webhook delivery and an API platform for external application connectivity. Task automation and integration are therefore first-class platform capabilities, not merely dashboard decoration.

References:
- Pronto Xi web interface and personalisation: https://www.pronto.net/erp-technology/web-interface/
- Pronto Xi API integration platform: https://www.pronto.net/erp-technology/api-integration-platform/
- Pronto Xi tasks and alerts: https://www.pronto.net/erp-technology/tasks-alerts/
- Pronto Xi manufacturing management: https://www.pronto.net/pronto-xi-erp/manufacturing-management/
- Pronto Xi asset and facility management: https://www.pronto.net/pronto-xi-erp/asset-facility-management/
- Pronto Xi application selector: https://discoveryourerp.pronto.net/
- SAAPRO feature and evaluation guide (independent Pronto recruitment specialist; useful comparison guide, not independent product certification): https://saapro.net/blog/pronto-xi/

Pronto's web-interface proposition is more than visual styling: users can configure preferences and favourites, adapt which information is visible, hide grid columns, pin and prioritise screen sections, and use a consistent interface on laptop/tablet/touchscreen. ANERP should compete on reducing clicks and training time, not by copying Pronto's visual design.

## 2. Capability comparison

| Business capability | Pronto Xi published position | ANERP source review | Product gap / acceptance requirement |
|---|---|---|---|
| General ledger, AP/AR, payments, receipts, banking | Core financial suite with multi-company, currencies, budgets and cost controls | **Present in source**: finance controllers, journals/ledger, supplier/customer money flows, GST/withholding and reconciliation workflows | Verify all month-end controls, period close, bank statement imports, posting/reversal matrices and consolidated reporting with representative data |
| Procurement and distribution | Purchasing, supplier processes, pricing, replenishment and landed costs | **Present / partial**: purchase orders, supplier invoices/matching, imports/landed-cost assessments, supplier returns and credit notes | Full scenario testing for partial receipts, backorders, price/quantity variance, duty/freight allocation, supplier disputes and return-to-credit cycle |
| Inventory and warehouse | Multi-location inventory, forecasting, bins, put-away, wave picking, replenishment, scanning, packing and dispatch | **Present / partial**: products, warehouses/bins, movements, counts, transfers/reconciliation, quarantine, replenishment, pick/dispatch and delivery proof routes | Confirm RF handheld UX, directed put-away, wave/batch pick optimisation, pack/ship controls, lot/serial/expiry traceability, capacity and peak-volume performance |
| Sales and retail | Sales orders, customer pricing, retail/POS and connected distribution | **Present / partial**: sales orders, price lists, POS, refunds/returns and delivery operations | Test multi-store till close, offline POS, promotions/discount stacking, customer credit exposure, e-commerce order sync and full margin reconciliation |
| HR and payroll | Employee data, payroll/resources, time and rostering capabilities | **Present / partial**: HR employee/leave/attendance paths and payroll runs, approvals and ledger posting | Independent PNG payroll/statutory validation, leave/roster/timesheet completeness, payroll exceptions, employee lifecycle and reconciliation sign-off |
| Manufacturing / MPS / MRP | Published manufacturing applications include planning, material requirements, capacity, scheduling, work orders, shopfloor, costing and quality | **Not implemented as an executable ANERP module** | New product area: BOMs, routings, MPS/MRP, capacity, work orders, WIP, scrap/rework, quality holds and actual-vs-standard costing |
| Assets, facilities, maintenance, field service and rental | Published asset lifecycle, maintenance/service calls, projects/resources and rental applications | **Not implemented as an executable ANERP module** | Asset register/depreciation, preventive maintenance, breakdown jobs, parts/labour, mobile work orders, service contracts, warranty, rental and lifecycle costs |
| CRM / e-commerce / customer portal | Published CRM, retail and connected external applications | **Partial / not established as a full CRM or customer portal** | Account/contact pipeline, customer activity timeline, quotes, campaigns, cases, self-service portal and secure integration with sales/orders |
| Business intelligence | Pronto positions embedded IBM Cognos Analytics and self-service reporting | **Partial**: operational reports and reporting controllers exist; Cognos-equivalent self-service semantic modelling is not established | Governed metric definitions, drill-down, custom report builder, scheduled delivery, row-level security, export governance and performance benchmarks |
| Integration platform | Pronto Connect publishes REST/web-service API connectivity, developer tools/SDK, event alerts, notification methods and webhook delivery | **Partial**: generic provider notification/webhook patterns and application integrations exist; a complete supported integration hub is not established | Versioned APIs, API keys/OAuth, idempotency, webhook signing, retry queues, dead-letter queue, event log, replay, mapping tools and integration health dashboard |
| Tasks and event alerts | Pronto publishes a configurable task/alert engine with event triggers, notification channels, audit logs and external webhook actions | **Partial**: company notifications and approval queues exist, but a general event-condition builder, user task designer and webhook management console are not established | User-created task rules, event subscriptions, escalation policy, delivery channel management, replay/quiet hours and a unified task inbox |\n| Audit, approvals and security | Published enterprise security, alerts and logs | **ANERP differentiator in source**: tenant-scoped permission model, audit trail, approval queue, MFA, encrypted staged payloads and appliance operations | Prove coverage across all sensitive controllers, records and privilege paths; run adversarial tenant isolation and immutable audit tests |
| Deployment and local control | Pronto Xi publishes SaaS, hosted and on-premises options | **ANERP differentiator in architecture**: customer-operated appliance/OVA and central licence/update integration | Real VMware export/import/boot, external backup restoration, host recovery, upgrade rollback and operational support acceptance |
| PNG localisation | Pronto's local payroll and tax examples are Australian-focused; exact localisation depends on implementation | **ANERP strategic differentiator in source**: PGK, PNG country/timezone defaults and PNG GST/withholding workflows | Independent PNG statutory/accounting review, live payroll scenarios and regulator-ready reports before claiming compliance |

## 3. Make ANERP easier to use than a traditional ERP

The interface should make the next correct action obvious and reduce repeated navigation. The following UX requirements are the target, not claims that they are all finished.

### Now in this branch
- **Searchable workspace:** find visible modules/screens by task name.
- **Personal favourites:** pin up to 12 screens per user and company.
- **Permission-aware links:** the launcher only displays current role-authorised routes; server-side route checks remain authoritative. Internal transaction scopes do not create duplicate shortcuts to the same overview page.
- **Sequential approvals:** companies can configure up to four distinct approval roles per operation; each stage signs off in order and the underlying transaction executes only after the final stage. An Owner/Admin cannot silently bypass a configured stage.
- **Approval progress:** users can see the stage, current approver role and prior approval history; prior approvers can inspect the history but cannot approve twice.
- **Created-record audit snapshots:** persisted tenant-owned Eloquent records created during an audited request are re-read and stored as the after-state, with model/table/record identity. Sensitive payroll, banking, tax, identity and health fields are masked in audit evidence.
- **Independent Finance CRUD scopes:** general-ledger journals, supplier bills and customer invoices now have separate read/create/update/delete scopes instead of inheriting the Finance Overview scope; existing built-in system roles receive a one-time scoped-permission backfill derived from their legacy grants.
- **Posting segregation:** journal creators are now persisted on the journal record and cannot post their own journals; the Payroll approval and journal-post controllers both enforce their precise submodule Update rights after tenant-safe record resolution.
- **Offboarding history preservation:** custom user foreign keys are discovered, nullable historical references are detached, and non-nullable attribution records retain only a pseudonymised, credential-rotated tombstone when required. The encrypted archive preserves full source values so an authorised restore is lossless.

### Next UX increments
1. **One consistent page frame:** common title/breadcrumb, company/branch context, page actions, help, alerts and save/cancel placement across every module.
2. **Remember my view:** per-user saved filters, column visibility/order, page size, sort and preferred landing screen; never persist sensitive values or override company policy.
3. **Task queues, not just module menus:** “My approvals”, “Receipts due”, “Orders needing action”, “Stock exceptions”, “Invoices unmatched”, “Payroll checks” and “Tasks assigned to me”. Each queue must be permission-scoped and linked to the source record.
4. **Create from context:** create a purchase order from a supplier, a receipt from an approved PO, a supplier invoice from a receipt, a sales dispatch from an approved order, and a journal from its originating subledger. Carry validated context forward so staff re-key less.
5. **Guided forms:** sensible defaults, inline validation, progressive disclosure, saved drafts and clear unsaved-change protection. Show mandatory fields only when relevant to the transaction.
6. **Keyboard and scanner first:** predictable focus order, shortcuts, barcode scanning and touch-sized controls for warehouse/retail. Do not make speed depend on mouse-only interactions.
7. **Plain-language exceptions:** explain what failed, which record is affected, what is safe to retry and who can resolve it. Never hide a failed posting or imply that a queued approval has completed.
8. **Responsive workflows:** test real phone/tablet screens for POS, scanning, approvals and field tasks; responsive CSS alone is not acceptance evidence.
9. **Accessible defaults:** readable contrast, keyboard operation, screen-reader labels and scalable text, with a stable layout in both light and dark themes.

## 4. Priority roadmap

### P0 — Release integrity (block production release until evidence is green)
- Close the actual regression set: archive/restore for custom user references, audit CSV scope and injection handling, UTC/PNG scheduler run history, sequential approval stage enforcement, workspace favourite isolation and the full route/action permission matrix.
- Audit snapshot coverage is currently automatic for bound Eloquent updates/deletes and created tenant-owned Eloquent models with a matching `company_id`. Raw query-builder/SQL inserts and application-level relationships without SQL foreign keys still require explicit controller/service audit hooks and test coverage.
- Encrypted account archives intentionally retain source payroll/banking, tax and identity values for complete restoration while filtering authentication credentials and tokens; this is different from audit logs, which must redact those values. Access to archives must remain restricted to authorised company administrators and the application encryption key. Legacy journals created before the creator column was introduced have no reliable creator attribution unless it can be proven from source audit evidence; do not infer it from the poster.
- Test every transactional route with both permitted and denied roles: create/update/delete, submit, approve/reject, post, receive, dispatch, reconcile, reverse, refund and cancel.
- Prove audit coverage and redaction for HR/payroll/finance identifiers. Separate genuine persisted before/after snapshots from request-only evidence in the audit UI. Include create events with the newly created record identity where the controller exposes it.
- Complete install/migration, container, security, application test and OVA packaging checks. Test a real OVA on VMware ESXi, then test backup, restore and upgrade rollback against a disposable QA company.
- Do not merge/release while checks fail or are unavailable.

### P1 — Close distribution and integration gaps
- Complete advanced warehouse execution: put-away, replenishment suggestions, batch/wave picking, pack/ship, lot/serial/expiry and scanner exception handling.
- Finish landed-cost and supplier variance workflows with auditable allocations and journal linkage.
- Build an integration hub: documented versioned API, webhook registration, signed callbacks, idempotency, bounded retries, dead-letter queue, replay, mapping and health visibility.
- Upgrade reporting with saved views, scheduled reports, drill-through and self-service measures with permission-safe data access.
- Add durable task inboxes, role queues and cross-module hand-offs.

### P2 — Broaden the product suite
- Merchandising: product/category assortment, price bands, promotions, effective dating, approval and audit, linked to stock and sales. Do not expose a placeholder module before those transactions exist.
- Asset and maintenance lifecycle for PNG businesses in retail, logistics, construction, mining and facilities.
- Manufacturing and MRP where target customers need production planning.
- CRM, customer portal and e-commerce integrations when sales workflows demand them.
- Add mobile-first service/field operations only after the underlying asset/work-order lifecycle exists.

## Phase 2 — visual organization, workflow controls and daily usability

Phase 2 is being developed on `feat/visual-org-phase-2`; it is not merged to `main`. The source implementation and automated tests below describe the branch state, not production acceptance. The PR head and workflow results are the release evidence to consult.

### Organization model and access

- The graph has a Company root with exactly one explicit Headquarters site beneath it. Other sites/branches use `branches.site_type`.
- Employees/users may hold multiple active roles and department assignments concurrently within the same company. The legacy `company_user.role_code` remains the primary-role compatibility field; permission evaluation unions active, branch-eligible roles. Owner/Admin global privilege is not granted by secondary-role assignment.
- Company-wide department definitions can be mapped to sites/branches, and sub-departments remain nested below departments.
- Permission changes are not merely visual: graph-managed role links are deactivated on explicit removal; stale graph-managed per-user grants are changed to deny while preserving the audit row. Legacy per-user grant lists are preserved when the graph does not contain an explicit permissions field.

### Operational relationship behavior

- `REPORTS_TO` writes effective-dated employee reporting lines.
- `ESCALATES_TO` is executed by a minute-scheduled runner. It finds pending approvals that exceed the configured delay, matches the source endpoint against the approval initiator/current stage, resolves active recipients from target users/roles/departments/employees (including secondary roles), and creates a notification. An event ledger makes delivery idempotent. Escalation notifications do not approve transactions.
- `TRANSFER_ROUTE` compiles a directed warehouse-to-warehouse route. Stock-transfer creation and dispatch, plus replenishment-created transfers, require an active published route. A separate role permission, `inventory.transfer.route.override`, explicitly authorizes bypass and is not grantable through per-user overrides. Route checks are repeated at dispatch.
- `APPROVAL_ROUTE` supports ordered role stages in addition to amount-limit policies. Approval stage sequence and active-role checks are enforced in the approval path.

### Reversible organization publishing

The organization editor includes validation, preview diffs, immutable version history, version diff and restore preview. Restore proposals compare the current published graph with the selected historical snapshot and require a server-validated `retain`, `reassign` or `deactivate` decision for each provisioned ERP record omitted from the target snapshot. Reassignment is constrained to active same-company records of a compatible type. Deactivation is soft; historical records are not hard-deleted.

### Canvas and workspace interaction

The Blade/Tailwind/Vanilla-JS editor supports three-layer drill-down through company/site, department/sub-department/employee and employee-linked user/assignment views. Breadcrumbs/back navigation preserve hierarchy context. Nodes expose both a visible `⋮` action menu and a right-click context menu; selecting a node updates the inspector without remounting the canvas so double-click drill-down remains available. This deliberately stays within the existing Blade, Tailwind CSS 4 and Vite/Vanilla-JS architecture rather than introducing a React-based graph dependency.

### PostgreSQL and background processing boundary

PostgreSQL RLS is enabled/forced for company-owned tables with company scope and optional branch filtering; SQLite skips PostgreSQL policy SQL. The escalation event table has its own company RLS policy. `companies` and `company_user` remain Laravel-controlled bootstrap tables because membership discovery/company selection must happen before a tenant context exists; Laravel active-company and branch middleware continue to authorize them. Tenant-scoped scheduled work uses `CompanyRlsContext::runForCompany()`; the audited Phase 2 tree contained no application `app/Jobs` classes.

### Phase 2 test evidence

The branch adds feature coverage for escalation execution/idempotency, warehouse route enforcement and override, replenishment transfer gating, restore-time dependency-aware deactivation, stale per-user grant pruning, SQLite wrapper/migration behavior and conditional PostgreSQL RLS policy behavior. The PostgreSQL-specific enforcement test intentionally skips when the test database role bypasses RLS. These tests and the four GitHub Actions workflows must pass on the final PR head; neither source presence nor a passing SQLite suite alone proves PostgreSQL production enforcement or OVA acceptance.

## 5. Non-negotiable product principles

- **One source of truth:** every operational posting must reconcile to inventory, subledger and general ledger.
- **No silent partial success:** every workflow returns a clear completed, pending, blocked or failed state with a traceable record.
- **Permission-first UX:** hiding a button is not security; server-side checks and tenant isolation are mandatory.
- **Reversible by design:** posted financial/stock operations use controlled compensating entries, not destructive edits.
- **PNG fit without overclaiming:** localisation is a design advantage only when independent statutory review and real business acceptance confirm it.
- **Modular delivery:** customers should enable the modules they need without exposing non-existent or unlicensed capabilities.
- **Evidence-based releases:** source presence, automated tests, appliance boot, real integration tests and customer acceptance are separate evidence levels.

## 6. Acceptance checklist for every module

A module is not “complete” until the following pass:
- Full create/read/update/archive lifecycle with company/branch isolation.
- Role matrix for every route and every consequential action, with positive and negative tests.
- Approval and segregation-of-duties checks where required.
- Audit event with actor, role, company/branch, action, result, source record and appropriately redacted before/after evidence.
- Balanced/reconciled subledger or stock effects where applicable.
- Duplicate submission/idempotency, retry, concurrency and failure recovery.
- Usable keyboard, touch and mobile/tablet workflows.
- Reports, exports, permissions, performance and operational logs.
- Fresh-install/migration and upgrade-path acceptance on the OVA.

**Positioning:** ANERP should not claim to be globally better than Pronto Xi based on a feature checklist. It can aim to be a better operational fit for PNG organisations by combining local workflows, customer-controlled OVA deployment, strong approvals/audit, fast role-based task navigation and transparent total cost—provided each claim is proven with real acceptance testing.
