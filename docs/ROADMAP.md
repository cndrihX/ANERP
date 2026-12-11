# ANERP roadmap

## Implemented and merged to main

1. **Foundation and deployment** — Laravel/Compose application, PostgreSQL, Redis, bootstrap and upgrade scripts, whole-appliance backup/restore, and OVA export/import tooling with automated mock validation.
2. **Authentication and tenancy** — first-owner setup, login/MFA, company membership, tenant isolation, company administration and branch access.
3. **Inventory and procurement foundation** — products, suppliers, warehouses, stock movements, transfers, purchase orders and goods receipt.
4. **HR and PNG payroll foundation** — employee records, attendance, leave, PAYE/superannuation calculations, payroll runs, approvals and payslips.
5. **Finance and accounting** — PGK chart of accounts, balanced journals, maker-checker posting, supplier bills, customer invoices, bank transactions/reconciliation and supplier payment allocation/posting.
6. **Reporting and analytics** — company/branch-scoped trial balance, P&L, balance sheet, bank movement, AP/AR ageing, approved payroll and inventory reports, CSV export and report-role authorization.
7. **Security and operations baseline** — deny-by-default permission matrix, TOTP MFA/recovery, company membership/invitations, branch attribution, append-only audit, account lifecycle archive/offboarding, backup/restore runbook and security scans.
8. **Inventory controls** — FIFO/moving-weighted-average costing, receipt cost layers, valued movement totals, valuation-policy locks, stock-count sessions, stale-count checks and independent variance approvals.
9. **Procurement and PNG tax controls** — supplier invoice matching, GRNI clearance, landed costs, supplier credits/returns, Customs assessments, GST evidence, Section 65A withholding and G1 preparation.
10. **Sales, POS and customer receivables** — receipts, allocations/advances/reversals, credit notes/refunds, sales orders, till sessions, provider-neutral EFTPOS settlement/reversal records, dispatch/delivery proof, statements, bins, cycle counts, quarantine and replenishment.
11. **Company workflow and audit hardening** — role-specific CRUD scopes, custom roles, sequential approval workflows/replay, created-record audit snapshots, immutable actor-attributed audit, notification retries/receipt handling, system-operation safeguards and per-user workspace favourites.

The hardening work was merged in OVA PR #1 as `14bdef66`. Its exact tested head passed 241 application tests (2,204 assertions), image/container builds, dependency/secret/container scans, clean install, migrations, encrypted backup/restore, mock OVA export/import safeguards and HTTP health checks.

## Remaining OVA product work

The following are not yet complete executable ANERP modules and remain roadmap work:
- Manufacturing/MPS/MRP, BOMs, routings, work orders, capacity and WIP.
- Fixed assets, facilities, preventive maintenance, field service and rental lifecycle.
- Full CRM, customer self-service and e-commerce.
- Governed self-service BI/semantic modelling and scheduled analytics.
- Complete customer-managed integration hub and general event/task designer.
- Advanced warehouse execution: directed put-away, wave/batch picking, and complete lot/serial/expiry traceability.

Audit capture covers tenant-owned Eloquent creation and bound-record changes. Raw SQL/query-builder writes and application-level relations without database foreign keys need explicit service/controller audit hooks and additional route-level verification.

## External production acceptance still required

- Actual VMware ESXi/vCenter export/import/boot and virtual hardware/network verification, then real backup, restore and upgrade rollback against a disposable QA company. CI currently uses a mocked `govc` fixture only.
- PNG accountant/payroll/tax adviser review of PAYE, superannuation, GST, withholding and G1 outputs. IRC/ITAS electronic filing is not performed by the application.
- Named PNG acquirer API, sandbox credentials and terminal certification for live EFTPOS authorisation and reversal.
- Live SMTP/SMS credentials/provider callback configuration and end-to-end delivery acceptance.
- Production private storage, malware scanning, monitoring, secret rotation, penetration/load testing, RPO/RTO exercise, training and customer UAT.
- Opening stock/balance migration and accountant-led inventory/subledger-to-GL reconciliation.

The roadmap distinguishes code and automated verification from external acceptance. Passing CI is not legal certification, payment-provider certification or proof of a live appliance deployment.
