# ANERP roadmap

## Implemented in the repository and merged to main
1. **Foundation and deployment** — Laravel/Compose application, PostgreSQL, Redis, repeatable bootstrap/upgrade scripts, backup creation, security baselines and mock OVF-to-OVA packaging validation.
2. **Authentication and tenancy** — login/logout, company membership selection and tenant middleware; first-owner setup.
3. **Inventory/procurement foundation** — products, suppliers, warehouses, stock movements, transfers, multi-line purchase orders, approval and goods receipt.
4. **HR and PNG payroll foundation** — employee records, attendance, leave approval, PNG PAYE/superannuation calculations, pay runs and payslips. HR/payroll role guards, employee-linked self-service leave, overlapping-leave controls, out-of-period exclusion and partial-employment proration are covered by tests.
5. **Finance/accounting foundation** — company chart of accounts, balanced manual journals, maker-checker posting, supplier bills, customer invoices, bank transactions/reconciliation and supplier payment allocation/posting. Finance role restrictions and active ledger-account validation are included.
6. **Reporting and analytics** — company-scoped trial balance, P&L, balance sheet, bank movement, AP/AR ageing, approved payroll and inventory movement reports, CSV export and report-role authorization.

## Integration work and next phases
7. **Production-readiness baseline** — deny-by-default role matrix, TOTP MFA, tenant administration and invitations, branch access, append-only activity audit, branch-aware payroll and inventory GL posting, security scans and backup/restore runbook are merged to `main` (PR #13). Production certification, penetration testing and target-host deployment remain external gates.
8. **Inventory controls** — FIFO/moving-weighted-average costing, exact valued movement totals, legacy cost replay, stock-count sessions, stale-count checks and independent variance approvals are merged to `main` (PR #14). Valuation method is locked after stock activity; opening-stock cutover and subledger-to-GL reconciliation remain required.
9. **Procurement and sales/receivables** — invoice matching, landed-cost allocations, supplier compliance/tax controls, receipts, POS, dispatch/returns and EFTPOS adapter settings are implemented in the Phase 9/10 feature stack; fresh dependency integration and full acceptance remain required.

The earlier Phase 10 feature PR #9 was merged only into the old Phase 9 branch. Its sales/POS/EFTPOS changes have been carried into clean mainline PR #15; they are not yet in `main`.

## External production acceptance still required
- PNG accountant/payroll adviser review of PAYE, superannuation, GST, withholding and statutory calculations/forms against current official guidance and actual business cases.
- IRC filing readiness and credentials; software-side calculation/reporting is not the same as submission or approval by IRC.
- Named PNG acquirer API specifications, sandbox credentials, signing requirements and terminal certification for live payment integration.
- Target ESXi/vCenter access for actual OVA export/import, virtual hardware/network mapping, restore drills, rollback and workload sizing.
- Production security/penetration testing, user acceptance, operational training and independent accounting review.

The roadmap distinguishes committed code and automated verification from external acceptance. A passing CI/build does not certify legal compliance, production deployment or third-party integration.
