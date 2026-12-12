# Employee governance and company controls

This release introduces the first governed implementation layer for HR and company-wide controls. The schema is added by migration 2026_12_12_000091_add_employee_governance_and_company_controls.php.

## Implemented in the OVA

- Employee creation and employee updates are limited to HR HOD and HR Manager memberships. Every new employee must have a department.
- HR Staff, HR Managers and HR HODs can upload employee ID images and supporting PDF files to private company storage. Attachment downloads are authenticated and company-scoped.
- Employee custom fields are stored as JSON values against the employee record. HR Managers submit field-definition requests; HR HOD approval applies the definition. Populated custom fields cannot be renamed, changed or deactivated.
- Department table definitions have a separate request/approval ledger. Managers submit; the relevant HOD approves. Company System Admin can create custom department records; data-bearing departments cannot be renamed or deleted.
- Company role management is restricted to owner/admin/company_admin. IT Manager no longer receives roles.manage.
- Product SKU, selling price and fee edits are held as pending requests. The requestor must have Sales pricing or Merchandising management permission; Sales RSM or Merchandising HOD approves before the catalogue values change.
- Barcode generation and removal are guarded by inventory.barcode.manage. The permission is assigned to configured warehouse, purchasing and merchandising profiles and can be changed through the company role matrix.
- The dashboard unread-notification count uses a red ripple attention indicator.
- Company System Admin can manage network printer configuration and per-user session ceilings. The session middleware enforces the configured 1–5 session limit per company membership.
- HR HOD can request employee offboarding. Company System Admin approval creates and verifies a full PostgreSQL database backup before the employee and company membership are deactivated. Approval-capable roles require a same-role replacement. Historical payroll, audit and ledger records are retained; this is safe offboarding, not irreversible physical erasure.
- Company notification delivery resolves the HR-maintained employee email for linked accounts, falling back to the login email, while retaining the company's configured SMTP transport.
- Multi-select export is available in the Employee directory and Product catalogue: CSV (Excel-compatible), print/PDF through the workstation print dialog, and email through company SMTP.

## Important integration limits

1. Employee custom fields are fully surfaced in the HR employee create/edit/table views. Department-specific table definitions are stored and approved, but dynamic values/editors still need to be integrated into each operational department table before those fields become usable there.
2. Employee and Product attachment forms are present. The generic private attachment endpoint supports selected supplier, purchase-order and customer-invoice entities, but each corresponding module still needs its own upload/list UI.
3. Bulk export endpoints include suppliers and customer invoices, but the current multi-select toolbar is integrated into Employee and Product tables. Other department tables still need their selection UI.
4. Browser security prevents a website from silently sending a print job to an arbitrary network IP. The configured printer list is displayed in the print workflow; the user must select the corresponding installed printer in the workstation print dialog.
5. Employee offboarding retains historical employee and business records and disables the company login. Any later legal erasure must be a separate, audited retention-policy operation.

## Verification requirements

The GitHub Actions workflows are the intended verification gate for PHP syntax, PostgreSQL migrations, tests, container build, dependency audit, secret scan and container scan. A run with no assigned runner and no executed steps is not a passing test. External printer, SMTP, ESXi and customer acceptance still require real environment tests.

## Account archive relationship discovery

The account archive now recognises additional integer user-attribution columns without SQL foreign keys (including performed/completed/cancelled/reversed/signed/checked/counted/executed-by naming patterns). Employee-owned child records can also be discovered through integer `worker_id`, `personnel_id` and `team_member_id` columns in addition to `employee_id` and `staff_id`.

Rows in tables without a company key are still included only when their employee reference matches employee IDs belonging to the target company. The archive manifest records the detected relationship columns so restore can relink captured user-attribution fields to the newly recreated, restricted account. Heuristic naming is not a substitute for a schema-specific relationship inventory; non-standard references must be reviewed against the live application schema before customer offboarding.
