# Visual Organization Architecture — implementation notes

## Current phase

The feature is isolated in `feat/visual-org-auto-provisioning`. It is a staged foundation and must not be treated as permission-safe full auto-provisioning until the deferred integration work is completed.

## Graph contract

A graph is a JSON object with `schema_version`, `nodes` and `edges`. Nodes have stable `id`, `type`, optional `entity_id`, `label`, `position` and `data`. Edges have `source`, `target` and `type`.

Supported node types: company, headquarters, branch, retail_store, warehouse, department, sub_department, cost_center, role, employee and user.

Supported edge types: CONTAINS, REPORTS_TO, ESCALATES_TO, APPROVAL_ROUTE, TRANSFER_ROUTE and ASSIGNED_TO.

## Security and lifecycle

- All editor and API endpoints run inside authenticated company access and MFA middleware.
- The controller additionally requires company.settings.manage, company-wide access, and an owner/admin/company_admin membership.
- Draft updates use an expected revision; stale writes return a conflict instead of overwriting another administrator's draft.
- Publishing revalidates the submitted graph, locks the architecture row, compiles supported entities in one database transaction, stores an immutable version snapshot and compiler manifest, and appends an audit event.
- Removing a node from the draft does not delete an existing ERP record.
- Existing entity references are checked against the active company before compilation.

## Implemented compiler stage

The current compiler stage creates/updates branch and retail-site records, warehouses, company departments/sub-departments and cost centres. It also records employee reporting/escalation lines and warehouse transfer routes when both endpoints reference existing same-company records.

The current compiler intentionally defers user and role assignment edges, approval route edges, and monetary approval-limit enforcement. These require a separate permission-safe integration with CompanyRoleService, CompanyAuthorizer and the live approval execution path. The schema provides employee assignment and approval-limit tables, but their complete UI/compiler/runtime enforcement is not yet complete.

## Operational requirements before production

1. Run Laravel migrations and the full PHPUnit suite against an isolated PostgreSQL database.
2. Add feature tests for cross-company references, branch/warehouse ownership, revision conflicts, publication rollback, role delegation and manager/approval cycles.
3. Integrate approval-route stages with CompanyApprovalPolicyService and enforce per-employee/role/department/branch/transaction limits at the point of approval.
4. Integrate employee department assignments with HR workflows without making department labels grant login permissions.
5. Add safe version restore using a reverse-diff preview; never delete or rewrite historical transactions.
6. Verify branch filters and PostgreSQL RLS, if enabled, for every affected operational query.
7. Perform customer UAT and backup/restore verification before applying the migration to a live OVA.

## UI notes

The current Blade page uses existing Tailwind utility classes, white cards, slate surfaces, blue actions, rounded corners and subtle shadows. The canvas is an isolated SVG/DOM implementation to avoid adding an unverified frontend build toolchain or changing global styles.

## Phase 2 Implementation Notes
- `APPROVAL_ROUTE` edges are validated for cycles/endpoints, compiled into the manifest, and can upsert `company_org_approval_limits`.
- `ApprovalController::approve()` enforces `company_org_approval_limits` inside the locked approval transaction prior to replay, blocking unmatched configured limits or amounts exceeding eligible stage limits.
- `OrganizationArchitectureService::reverseDiff()` and `restoreVersion()` support version comparison and transactional snapshot restoration by creating a new version record and audit event while preserving prior version history.
- Independent CI / external environment verification remains separate from local test runs; PR #17 stays in draft.
