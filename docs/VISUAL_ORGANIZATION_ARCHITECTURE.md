# Visual Organization Architecture — implementation status

## Current status

The Visual Organization Architecture foundation was merged to `main` in PR [#17](https://github.com/cndrihX/ANERP/pull/17). It is a staged company-administration and provisioning capability. A graph edge being accepted and saved does not automatically mean that a corresponding HR, warehouse or approval workflow has been provisioned.

## Graph contract

A graph is a JSON object with `schema_version`, `nodes` and `edges`. Nodes have stable `id`, `type`, optional `entity_id`, `label`, `position` and `data`. Edges have `source`, `target` and `type`.

Supported node types: `company`, `headquarters`, `branch`, `retail_store`, `warehouse`, `department`, `sub_department`, `cost_center`, `role`, `employee` and `user`.

Supported edge types: `CONTAINS`, `REPORTS_TO`, `ESCALATES_TO`, `APPROVAL_ROUTE`, `TRANSFER_ROUTE` and `ASSIGNED_TO`.

## Security and lifecycle

- The editor routes are inside the authenticated company route group, which applies active-company access, session-limit, MFA, licence, permission, approval-workflow and activity-audit middleware.
- The controller additionally requires `company.settings.manage`, company-wide access and an active company membership with role `owner`, `admin` or `company_admin`.
- Draft writes require the current revision. Stale writes are rejected instead of overwriting another administrator's changes.
- Draft save, graph validation and publish are separate controller actions. Publish revalidates the graph, locks the company architecture row, compiles supported entities in one database transaction, creates an immutable version snapshot with validation report/compiler manifest, updates the published version and writes an audit event.
- Removing a node from the graph does not delete the corresponding existing ERP record.
- Referenced entities and branch/department/cost-centre scopes are checked against the active company before they are compiled or assigned.

## Implemented compiler behavior

The current `OrganizationArchitectureService` compiler:

1. Creates or updates company-scoped branch and retail-store records, warehouses, departments/sub-departments and cost centres.
2. Creates or updates company-defined roles using registered permission codes. Built-in system-role permissions are protected, and the publishing user's delegation authority is checked through `CompanyRoleService::canDelegateRole()`.
3. Compiles employee-to-department assignments into `employee_org_assignments`, including primary and secondary assignments.
4. Compiles employee-to-role assignments into the employee's company membership, while enforcing company and branch scope restrictions.
5. Accepts only known, grantable per-user permission overrides. Protected approval, posting, audit, role-management and company-wide permissions cannot be granted through these overrides.
6. Compiles eligible `APPROVAL_ROUTE` edges with an amount limit into `company_org_approval_limits`. The edge data can specify module, submodule, action and currency; the compiler associates the limit with a role or employee endpoint. `ApprovalController::approve()` applies configured limits during the locked approval transaction.

### Graph relationships that are not yet operational workflows

- `CONTAINS` is used for supported parent/child provisioning, including branch-to-warehouse and department hierarchy relationships.
- `ASSIGNED_TO` is used for employee department, role-membership and linked-user assignments.
- `APPROVAL_ROUTE` currently provisions an eligible amount-limit record; it does **not** configure an ordered multi-stage approval sequence.
- `REPORTS_TO`, `ESCALATES_TO` and `TRANSFER_ROUTE` are accepted as graph relationships and retained in graph/version data, but this compiler does not yet materialize them as HR reporting lines, escalation policies or warehouse transfer workflows. Do not treat those edges as active operational controls.

## Version comparison and restore boundary

`OrganizationArchitectureService::reverseDiff()` calculates graph changes between versions. `restoreVersion()` revalidates and recompiles a selected snapshot inside a transaction, creates a new version record, advances the published version and writes an audit event; it does not overwrite or delete the historical version being restored.

These are currently service-layer capabilities. `CompanyOrganizationArchitectureController` and `routes/web.php` expose the page, draft-save, validate and publish actions only. There is no controller route or UI action for version diff/restore yet.

## Automated verification already completed

The organization compiler feature tests in `tests/Feature/OrganizationArchitectureCompilerTest.php` cover:

- Department parent-before-child compilation, primary/secondary employee department assignments, role membership and grantable per-user permission compilation.
- Rejection of cross-company warehouse and cost-centre branch references.
- Rejection of role delegation beyond the publishing user's authority.
- Rejection of protected per-user permission overrides.
- Approval-route amount-limit compilation, reverse-diff generation and version restoration.

For PR #17, GitHub Actions passed on head commit `2a98a9fb26ecb443489a5aecdbc60a1696cab1d3`: ANERP CI, container build, security checks and the Phase 1 clean-install/migration/application-health smoke test. These automated checks do not replace production OVA validation, independent review or customer UAT.

## Remaining integration and release work

1. Decide whether `REPORTS_TO`, `ESCALATES_TO` and `TRANSFER_ROUTE` should remain diagram-only or be integrated with their respective HR and warehouse workflows. Until implemented and tested, they must not be represented as active controls.
2. If version management is intended for administrators, add authorized controller routes and UI for reverse-diff preview and restore, then test company scoping, authorization, concurrency, audit events and rollback behavior.
3. If graph-defined approval routes are intended to create multi-stage workflows, integrate ordered stages with `CompanyApprovalPolicyService`; retain the current amount-limit enforcement and test direct-action, escalation and bypass cases.
4. Complete HR integration for employee department/reporting assignments without using department labels as login permissions.
5. Verify branch/data filters and PostgreSQL row-level security, where enabled, across every affected operational query.
6. Complete customer UAT and a witnessed full-appliance backup/restore exercise before applying the capability to a live OVA.

The broader release blockers remain tracked separately: [#3 PNG payroll statutory review](https://github.com/cndrihX/ANERP/issues/3), [#4 GST/Section 65A and IRC filing evidence](https://github.com/cndrihX/ANERP/issues/4), [#5 independent penetration test and customer UAT](https://github.com/cndrihX/ANERP/issues/5), and [#6 witnessed OVA recovery and opening-balance reconciliation](https://github.com/cndrihX/ANERP/issues/6).

## UI notes

The Blade page uses existing Tailwind utility classes, white cards, slate surfaces, blue actions, rounded corners and subtle shadows. The canvas is an isolated SVG/DOM implementation; it does not add a separate frontend build toolchain or change global styles.
