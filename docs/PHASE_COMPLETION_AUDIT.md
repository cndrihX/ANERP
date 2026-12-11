# ANERP implementation and release audit — 11 December 2026

This register separates **code merged to main**, **automated verification**, and **external production acceptance**. A passing CI run proves the tested source and fixtures passed; it does not certify statutory compliance, a live payment provider, or a real VMware installation.

## Repository and release state

- Canonical OVA repository: [cndrihX/ANERP](https://github.com/cndrihX/ANERP), branch `main`.
- Central Web platform: [cndrihX/ANERP-WEB](https://github.com/cndrihX/ANERP-WEB).
- OVA hardening PR #1 was merged to `main` as `14bdef66fe6a1e91edecac186941da2a9dd3b924`.
- The hardening change includes company-scoped role/CRUD administration, approval-stage enforcement and replay, actor-attributed immutable audit, created-record Eloquent snapshots, account archive/offboarding safeguards, notification delivery retry/receipt handling, system-operation controls, and personal workspace favourites.
- The Phase 9 procurement/tax workflows and Phase 10 sales/receivables/POS workflows are in `main`; the former Phase 9/10 stack has been reconciled with the current mainline rather than force-merging unrelated branch history.

## Exact-head automated verification

The merged hardening head `fe53f55ff1acfec2d8fad01638bf5f73561d33fb` passed:

- **Application and tenant/reporting suite:** 241 tests, 2,204 assertions.
- **Container build:** successful.
- **Deployment image build:** successful.
- **Security workflow:** PHP dependency audit, secret scan and container vulnerability scan successful.
- **Foundation/deployment workflow:** deployment-script validation, Compose validation, encrypted appliance-backup packaging, isolated restore verification, mock OVF-to-OVA export/checksum, safe mock ESXi OVA import, clean bootstrap, fresh-database migrations, repeat-bootstrap credential preservation, upgrade backup, database restore drill, upgrade-failure recovery, migration status and HTTP `/up` health check all passed.

The ESXi export/import checks above use a mocked `govc` fixture. They verify script behaviour and package structure; they are **not** a real hypervisor export, import or boot test.

## Implemented phases in main

### Phases 1–3 — platform foundation, authentication/tenancy, inventory and procurement foundation
Laravel/Compose deployment, PostgreSQL and Redis, bootstrap/upgrade, first-owner setup, company membership and tenant boundaries, product catalogue, suppliers, warehouses, stock ledger, transfers, purchase orders and goods receipt.

### Phase 4 — HR and PNG payroll foundation
Employee records, attendance, leave, payroll runs, PNG PAYE/superannuation calculations, approvals and payslips, with role and period safeguards.

### Phase 5 — finance and accounting foundation
PGK chart of accounts, balanced double-entry journals, maker-checker posting, supplier bills, customer invoices, bank transactions/reconciliation and supplier payments/allocations.

### Phase 6 — reporting and analytics
Company/branch-scoped trial balance, P&L, balance sheet, bank movement, AP/AR ageing, payroll and inventory reports, CSV export and report-role authorization.

### Phase 7 — production-readiness and security baseline
Deny-by-default permissions, TOTP MFA/recovery codes, company membership/invitations/administration, branch access/attribution, append-only audit, security checks and backup/restore runbook.

### Phase 8 — inventory valuation and stock-count controls
FIFO and moving-weighted-average costing, receipt cost layers, valued movements, historical cost initialization, valuation-policy locks, stock counts, stale-count checks and independent variance approval/GL posting.

### Phase 9 — procurement and PNG tax controls
PO/receipt/supplier invoice matching, GRNI clearance, landed-cost allocation, supplier expense and stock-return credits, Customs assessment capture, domestic/import GST evidence, Section 65A supplier withholding/remittance, customer GST withholding certificates and G1 return preparation. AP/AR ageing nets posted receipts, credits, supplier payments and supplier stock returns.

### Phase 10 — sales, POS and customer receivables
Customer receipts/allocations/advances/reversals, credit notes/refunds, credit limits/holds, multi-currency invoice/receipt snapshots and realised FX, sales orders, POS till/cash controls, provider-neutral EFTPOS settlement/reversal records, dispatch/delivery runs, proof-of-delivery evidence, statements/reminders, warehouse bins/barcodes, cycle counts, quarantine and replenishment.

These are implemented source workflows with automated tests. Their presence must not be read as evidence that every third-party integration or business acceptance scenario has been completed.

## Remaining product implementation gaps

The current OVA does **not** include executable end-to-end product modules for:
- Manufacturing, MPS/MRP, work orders, capacity and WIP.
- Fixed-asset lifecycle, facilities, preventive maintenance, field service and rental.
- A full CRM/customer pipeline, customer self-service portal or e-commerce suite.
- Cognos-equivalent self-service semantic BI, governed metric designer and scheduled analytics.
- A complete integration hub with customer-managed API credentials, mapping, event replay and integration-health console.
- A general user-designed event/condition task engine and unified cross-module task inbox.
- Advanced warehouse execution such as wave/batch picking, directed put-away, and complete lot/serial/expiry traceability.

These remain roadmap items. Do not expose them as finished capabilities in sales material or the Web evaluation.

## External production acceptance still required

- Actual export of the powered-off OVA from the target VM, import into a separate ESXi inventory, guest hardware/network validation, first boot, persistence, rollback and real backup/restore drill. No live ESXi/vCenter operation was performed in this verification.
- Independent PNG accountant/payroll/tax-adviser review of PAYE, superannuation, GST, Section 65A and G1 calculations/forms against current guidance and representative company cases. The software does not electronically file with IRC/ITAS.
- Named PNG EFTPOS/acquirer specifications, sandbox credentials, signing and terminal certification for live authorisation/reversal. The provider-neutral/local HMAC adapter is not live acquirer certification.
- Live SMTP/SMS credentials and provider callback configuration, including accepted delivery and failure/retry reconciliation tests. Code-level notification retry and receipt handling do not prove delivery by a real provider.
- Production private-storage/retention/malware scanning, monitoring/alerting, secret rotation, independent penetration test, load test, RPO/RTO exercise, user training and formal customer UAT.
- Opening stock/balance migration and subledger-to-GL reconciliation with accountant and stock-controller sign-off.

## Audit and verification boundaries

Created-record snapshots capture tenant-owned Eloquent models with a matching company_id; bound-record update/delete snapshots are captured separately. The request-scoped SQL observer also records recognized query-builder/SQL mutation attempts by operation and table, with counts, duration and value-free SQL fingerprints; CTE-wrapped writes are surfaced as unparsed_write when the target cannot be mapped safely. This is statement-attempt telemetry, not proof of a committed row change: rolled-back writes can still appear. Row-level before/after evidence for query-builder and raw SQL paths still requires an explicit CompanyAuditRecorder domain hook or equivalent route-specific snapshot. The automated regression covers insert, update, delete, truncate, writable CTE and rollback behavior and verifies that bound values are not copied into audit metadata.

The offboarding archive service discovers single-column PostgreSQL foreign keys to users/employees and supplements them with naming heuristics for integer reference columns. It scopes copies by company or by tenant-owned employee IDs and deliberately does not copy an unscoped row into one company's archive based only on a global user ID. Heuristic discovery is not exhaustive: unusual column names, JSON-embedded IDs, polymorphic references, composite relationships and undocumented cross-module links require schema review and explicit tests. Required historical references can retain a pseudonymised, login-disabled identity tombstone. Do not infer historical journal creators where source evidence does not establish them.

The audit log redacts sensitive payroll, banking, tax, identity and health information. Encrypted account archives serve a different purpose: they preserve the authorised restore data while filtering authentication credentials/tokens. Archive decryption and restoration remain restricted to authorised company administrators and the configured application encryption key.

## Release position

The exact tested hardening commit passed its application, image, security and clean-install/restore smoke workflows before merge. This is a strong source-level and automated deployment baseline, **not** production certification. Do not claim ANERP is production-certified, legally certified, or deployed on ESXi until the external acceptance evidence above is complete.


## Reconciliation after 11 December inbox/dashboard delivery

The following changes are now merged after the hardening baseline described above:

- ANERP OVA PR #7, merge `244ac2133771bf9c0152789255d297ee5db86417`: company/user-scoped notification inbox search, category/read-state/date filters; approval inbox requester/role/action/note, module/status/date filters. Existing department-scoped audit investigation filters remain in place.
- ANERP-WEB PR #7 (advanced multi-condition table query), PR #9 (dashboard invoice/activity explorer), and PR #4 (mobile navigation shadow correction) are merged in the companion repository. The Web dashboard explorer supports search, date filtering, pagination and filtered CSV export; role-sensitive invoice balances remain excluded for roles without the relevant data permission.
- Exact-head GitHub Actions for OVA merge `244ac213` report ANERP CI and security checks successful; the container build also completed successfully. The exact-head Web Platform workflow for Web merge `106ef199` completed successfully. Vercel Preview did not create a deployment for that head because the account hit its daily deployment rate limit; source CI success is not a hosted-preview acceptance.
- The OVA sequential approval-stage migration `2026_12_11_000086_add_sequential_approval_stages.php`, policy/controller handling, and replay regression test are present in main. The regression test verifies ordered HR stages, denies out-of-order approval, and prevents execution before the final stage.

## Merchandising implementation and catalogue registration (workflow c3baad208863d19ffef3aaf09c07188bafacbc43; catalogue integration a9b3a979dba81bea8db502eadc939710edb2d45b)

The Merchandising workflow is implemented and registered in OVA main. The catalogue integration exposes the campaign route to navigation, role administration, CRUD permission generation and the audit scope:

- Tenant- and branch-scoped campaign and assortment tables, with company-scoped product validation and SKU uniqueness.
- Campaign draft create, edit, cancel and delete (delete is restricted to draft/cancelled records); assortment items carry product, display placement, target quantity and promotional price.
- Native workflow transitions: draft → submitted → approved/rejected → active → completed. Submission uses the Merchandising approval policy and an independent approver; the submitter cannot approve their own campaign, including when the submitter is a HOD.
- Fine-grained CRUD route registration, Merchandising permissions, merchandising_hod approval defaults, and a separate audit.view.merchandising scope. `CompanyModuleCatalog` now registers the campaigns submodule; staff receive read/create defaults, managers and HODs receive update through their legacy grants, and delete remains opt-in.
- Explicit before/after snapshots for campaign and assortment mutations, including deletion; audit records retain the prior state after a draft is deleted.
- Feature tests cover staff/HOD separation, independent HOD approval, activation, draft edit/cancel/delete, product validation, tenant isolation, row-level audit snapshots and scoped audit access.

The matching ANERP-WEB main branch adds the synthetic Merchandising catalog, campaign register fixtures, role-based create/submit/approve/reject/activate/complete actions, three Merchandising evaluation accounts, and a read-only evaluation administrator. Active OVA campaigns now also price eligible sales orders automatically; campaign references persist onto customer invoice lines without mutating product base prices. Its PostgreSQL function checks the fixed demo tenant, active membership, role permissions, user overrides and separation of duties.

The OVA and Web implementations are merged and exact-head CI passed. The demo migration/seed are applied and verified on the target database. Hosted acceptance is still pending: the latest Web main commit has no Vercel Preview deployment because the project's daily deployment quota was exhausted. Do not call it hosted-tested until a Preview reaches READY and browser acceptance is completed. The Web demo ledger remains synthetic and separate from the operational OVA.

## Current release gates (not completed by source merges)

1. Real powered-off VMware ESXi/vCenter OVA export, separate-inventory import, guest boot/network/persistence validation, rollback and actual appliance backup/restore. The existing automated OVF/OVA and import tests use mocked `govc`, not a real hypervisor.
2. Independent PNG accountant/payroll/tax-adviser review of PAYE, superannuation, GST, Section 65A and G1 outputs, followed by IRC/ITAS filing-readiness assessment. The application prepares records/forms; it does not electronically file statutory returns.
3. Named EFTPOS acquirer/terminal sandbox and certification for live authorisation, settlement and reversal.
4. Live SMTP and SMS provider credentials, callback acceptance, and delivery/failure/retry reconciliation.
5. Independent penetration test, production load test, private-storage retention/malware controls, monitoring/alerting and secret-rotation evidence.
6. Customer opening-balance/stock migration reconciliation and formal business UAT/sign-off.
7. Hosted Web Preview must reach Vercel READY and pass authenticated route/role tests; GitHub Actions success alone does not satisfy this gate.

These gates require external infrastructure, credentials, independent reviewers or customer sign-off. They cannot be truthfully marked complete by repository changes or mocked CI. Until their evidence is attached to the release record, ANERP remains **source/automated-test ready with external acceptance outstanding**, not production-certified.
