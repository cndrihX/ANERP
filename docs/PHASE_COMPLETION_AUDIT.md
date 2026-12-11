# ANERP phase completion audit — 9 December 2026

This is the current mainline release register. “Merged” means the code is in \`main\`; it does not mean the system is production-certified. A phase is complete only after its exact-head tests, migrations, security checks, deployment smoke tests and applicable external acceptance gates pass.

## Repository state

- Repository: \`casndrih/ANERP\`.
- Default branch: \`main\`.
- Phases 1–8 are implemented in mainline. Phase 7 was merged in PR #13 and Phase 8 in PR #14.
- Phase 9 procurement and Phase 10 sales/receivables/POS are being integrated together in clean mainline PR #15. They are not yet merged.
- The old Phase 9/10 feature-stack history was not force-merged. A clean integration branch was created from current main and only its Phase 9/10 code delta was applied.
- Phase 1 clean-install/deployment workflow validates scripts, Compose, clean install, migrations, upgrade backups, restore drill, HTTP health and mock OVF-to-OVA packaging. A mocked export is not a real ESXi export.
- The latest Phase 9/10 application run previously passed 176 tests and failed 5; the failures exposed an unnetted AP/AR ageing report and one incomplete Section 65A test fixture. The report now nets posted customer receipts, customer credits, supplier payments, supplier credits and supplier stock-return credits. The Section 65A fixture now includes its required creator. A new exact-head CI run is in progress; do not mark Phase 9/10 complete until it is green.

## Phase status

### Phases 1–3 — foundation, authentication/tenancy and inventory/procurement foundation
**Merged to main.** Includes Laravel/Compose deployment, first-owner setup, authentication, company membership, tenant isolation, product catalogue, suppliers, warehouses, stock ledger, inter-warehouse transfers, purchase orders and goods receipt.

**Remaining release gates:** real ESXi export/import and recovery drill; opening-data migration and reconciliation; full company/branch permission review; operational user acceptance; workload sizing and production security testing.

### Phase 4 — HR and PNG payroll
**Merged to main.** Includes employee records, attendance, leave, payroll runs, PNG PAYE/superannuation calculations, maker-checker approval and payslips. Phase 4 follow-up safeguards (employee login links, duplicate-period protection, leave and payroll approval locks) are included in PR #11.

**Remaining release gates:** independent PNG payroll-adviser review of statutory edge cases; annual and special-case calculations; real payment/remittance integration; year-to-date reconciliation and payroll UAT.

### Phase 5 — finance and accounting
**Merged to main.** Includes PGK chart of accounts, balanced double-entry journals, maker-checker posting, supplier bills, customer invoices, bank transactions/reconciliation and supplier payment allocations/posting.

**Remaining release gates:** fixed assets/depreciation, budgets/cost centres, period locks and year-end close, complete tax adjustments and filing, bank-feed integrations, accountant review and opening-balance reconciliation.

### Phase 6 — reporting and analytics
**Merged to main.** Includes company/branch-scoped trial balance, profit and loss, balance sheet, bank-linked cash movement, AP/AR ageing, approved payroll and inventory movement reports, CSV export and report-role authorization. PR #12 passed application tests, container builds, clean install, migrations, backup/restore and mock OVA packaging checks before merge.

**Remaining release gates:** XLSX/PDF and scheduled delivery, classified cash-flow reporting, saved filters/consolidation where required, accountant verification against production ledgers.

### Phase 7 — production readiness and security baseline
**Merged to main (PR #13).** Includes deny-by-default permissions, TOTP MFA and recovery codes, company membership/invitations/administration, branch access and attribution, append-only audit protection, branch-aware payroll/inventory journals, security scans and backup/restore runbook. CI, secret scan, PHP dependency audit, container vulnerability scan, image builds and the clean-install/backup-restore/health smoke test passed before merge.

**Remaining release gates:** independent penetration test, monitoring/alerting, private-storage and backup operations, secret rotation, RPO/RTO exercise, production load test, operator training and formal user acceptance.

### Phase 8 — inventory valuation and stock-count controls
**Merged to main (PR #14).** Includes FIFO and moving weighted-average valuation, receipt cost layers, exact movement values, historical cost-balance initialization, valuation-policy lock after stock activity, stock-count drafts/stale-count checks and independent variance approval/GL posting. The Phase 8 exact-head run passed the 70-test application suite, builds, dependency and secret scans, Trivy scan and clean-install/migration/backup/restore smoke test before merge.

**Remaining release gates:** physical opening-stock count and value reconciliation, inventory subledger-to-GL reconciliation, valuation cutover rehearsal, batch/lot/serial/expiry tracking as needed, and accountant/stock-controller sign-off.

### Phase 9 — procurement and PNG tax controls
**In clean mainline PR #15; not yet merged.** Includes PO/receipt/supplier invoice matching, GRNI clearance, landed-cost allocation, supplier expense and stock-return credits, Customs-assessment capture, domestic/import GST evidence controls, Section 65A supplier withholding/remittance, customer GST withholding certificates and G1 return preparation. AP/AR ageing has been updated to net posted receipts, supplier/customer credits and supplier stock returns.

**External limitations:** no automated IRC/ITAS electronic filing; G1/Section 65A snapshots require accountant review. Customs HS classification and assessed rates must be verified by the authorised importer/customs broker. Supplier advice and statutory filing are not performed automatically.

### Phase 10 — sales, POS and customer receivables
**Included in PR #15 with Phase 9; not yet merged.** Includes customer receipts/allocations/advances/reversals, customer credit notes/refunds, customer credit limits/holds, multi-currency invoice/receipt snapshots and realised FX entries, sales orders, POS till/cash controls, provider-neutral EFTPOS settlement/reversal records, dispatch/delivery runs, POD evidence, customer statements/reminders, warehouse bins/barcodes, cycle counts, quarantine, and replenishment. Resellable returns restore FIFO source-layer costs where provenance is available; ambiguous legacy values are blocked rather than guessed.

**External limitations:** named acquirer/bank APIs and live terminal authorisation/reversal require provider specs, credentials and sandbox certification. Local HMAC JSON adapter certification is not live-terminal certification. POD image uploads are evidence files, not cryptographic signatures. Mail delivery, private-storage retention/malware scanning and production UAT require deployment configuration.

## Production and OVA status

- The OVA script validates and packages an export from an existing, powered-off ANERP VM via \`govc\`.
- CI has verified mock OVF-to-OVA packaging and checksum generation.
- No real OVA has been exported or imported, and no live ESXi deployment has been performed in this session because target ESXi/vCenter access and authorised credentials were not available.
- Before production: export from the actual VM, import into a separate ESXi inventory, verify guest hardware/network, boot, database persistence, backup/restore and rollback, then perform workload and security acceptance.

## Final release gates

- [ ] PR #15 exact-head application tests pass.
- [ ] All Phase 9/10 migrations apply on a clean PostgreSQL database.
- [ ] Docker application and Nginx images build; dependency, secret and container vulnerability checks pass.
- [ ] Clean bootstrap, repeat bootstrap, upgrade backup, backup restore drill and HTTP health checks pass.
- [ ] Tenant/branch, maker-checker, AP/AR, GST, Section 65A, sales returns, POS/EFTPOS and stock valuation tests pass.
- [ ] Accountant/payroll/tax adviser and customs broker review completed for applicable PNG rules.
- [ ] Acquirer/terminal sandbox and live credentials supplied and tested if EFTPOS live processing is required.
- [ ] Private storage, SMTP, monitoring, security testing, restore and load acceptance completed.
- [ ] Actual OVA exported/imported and target ESXi boot/persistence/recovery validated.

Do not describe ANERP as production-ready or the OVA as deployed until the applicable external acceptance gates are evidenced.
