# Visual Organization Architecture — implementation status

## Current status

The initial Visual Organization Architecture foundation was merged to `main` in PR [#17](https://github.com/cndrihX/ANERP/pull/17). Phase 2 is being developed on `feat/visual-org-phase-2` and is not merged to `main`; its PR/CI state must be checked before describing it as release-complete. A graph edge becomes an operational control only where both compilation and the corresponding runtime integration described below are present.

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
6. Compiles eligible amount-limit `APPROVAL_ROUTE` edges into `company_org_approval_limits`, and ordered stage routes into `company_approval_policies.approval_stage_role_codes`. The approval runtime checks the current stage and role membership; the final approval executes only after the configured sequence is satisfied.
7. Compiles `REPORTS_TO` into effective-dated `employee_reporting_lines`, `ESCALATES_TO` into `company_org_escalation_routes`, and `TRANSFER_ROUTE` into directed `company_branch_transfer_routes` whose endpoints must be active warehouses in the same company.

### Operational workflow integrations

- `CONTAINS` provisions supported company, Headquarters, branch/site, warehouse, retail-site and department hierarchy relationships. The graph requires exactly one Company root and one explicit Headquarters site directly below it. Site classification is stored in `branches.site_type`.
- `ASSIGNED_TO` supports multiple concurrent department and role assignments for an employee/user in the same company. The legacy `company_user.role_code` remains the primary-role compatibility field; active secondary roles are resolved through `company_user_roles`. Effective permissions are the union of active, branch-eligible roles. Owner/Admin privilege remains tied to the legacy primary membership role and cannot be obtained as a secondary role.
- `REPORTS_TO` writes effective-dated employee reporting relationships. Ending a relationship preserves its historical row rather than deleting it.
- `ESCALATES_TO` is executed by `anerp:organization-escalations`, scheduled every minute. The runner evaluates active routes against pending approvals after `after_minutes`, matches the route source (initiator user/employee/department/current stage role), resolves active target recipients (including secondary role assignments), and sends a company notification. `company_org_escalation_events` tracks route/request/recipient deliveries to avoid duplicate sends and permits retries after failures/stale claims. This is notification escalation; it does not approve or mutate the underlying transaction.
- `TRANSFER_ROUTE` creates a directed warehouse-to-warehouse route. Stock-transfer creation and dispatch require the exact active route. Warehouse replenishment can create a pending transfer only when the selected source/destination route is active. Users with the separately permissioned `inventory.transfer.route.override` role permission can bypass the route check; direct per-user overrides cannot grant this protected permission. Dispatch rechecks the route, while a transfer already in transit may still be received if its route is later deactivated.
- `APPROVAL_ROUTE` supports amount limits and ordered approval stages. The graph compiler validates stage order and roles; approval execution remains guarded by the existing company approval controller and SoD checks.

A relationship appearing in a draft is not yet operational: the graph must be validly published, endpoints must belong to the active company, and the runtime action must use the relevant service/controller. Route deactivation prevents new transfers/dispatches, and the historical transfer itself remains intact.

## Version comparison, preview and restore

`OrganizationArchitectureService::reverseDiff()` calculates node and relationship diffs between immutable versions. Authorized controller routes expose version history, version diff and restore preview/actions.

Restore revalidates the target snapshot, compares it with the currently published graph, and creates a dependency-aware proposal for every provisioned ERP record present in the active graph but absent from the restored snapshot. The administrator must explicitly choose `retain`, `reassign` or `deactivate` from the actions the server deems safe. Reassignment targets are resolved server-side from active records in the same company and must be of a compatible ERP type. The proposal is checked again and applied in the same transaction as the restore. Deactivation sets the record inactive; reassign/deactivate never hard-delete the historical source row. The target snapshot remains immutable and the restore creates a new version plus an audit event.

The browser editor requests a restore preview, gathers a decision for every removed provisioned node, and submits those choices to the server. Server-side validation remains authoritative; a client cannot invent a target record or omit required decisions.

## Automated verification and current branch coverage

The Phase 2 branch adds and extends feature coverage in:

- `OrganizationWorkflowCompilerTest`: employee reporting, escalation/transfer route compilation and ordered approval stage creation.
- `OrganizationEscalationRunnerTest`: due approval escalation, active secondary-role recipient resolution and duplicate notification prevention.
- `OrganizationTransferRouteEnforcementTest`: absent/inactive route blocking, active-route allowance, dispatch recheck, protected override and replenishment transfer enforcement.
- `OrganizationArchitectureCompilerTest`: restore removal preview, required decisions, soft deactivation, stale graph-managed permission pruning and role deactivation.
- `OrganizationArchitecturePlanServiceTest`: dependency-aware retain/reassign/deactivate proposals.
- `CompanyRlsContextTest`: SQLite no-op wrapper, migration presence and PostgreSQL company/branch plus escalation-event RLS checks (the PostgreSQL integration case skips when the configured role is superuser or has `BYPASSRLS`).

The PR #17 checks passed on its historical head commit `2a98a9fb26ecb443489a5aecdbc60a1696cab1d3`: ANERP CI, container build, security checks and the Phase 1 clean-install/migration/application-health smoke test. Phase 2 tests/CI are **pending until the current PR head is run**. Automated checks do not replace production OVA validation, independent review or customer UAT.

## Remaining integration and release work

1. Run the full Phase 2 feature suite and all four repository GitHub Actions workflows against the latest PR head; resolve all failures before review/merge.
2. Run PostgreSQL RLS tests with the same non-superuser, non-`BYPASSRLS` database role used by the deployed application. RLS is defense-in-depth; Laravel authorization and branch middleware remain authoritative.
3. Confirm every additional tenant-scoped scheduler or future queue job uses `CompanyRlsContext::runForCompany()` around its tenant unit of work. The audited tree currently has no `app/Jobs` job classes; do not introduce tenant database work in future queued handlers without this wrapper.
4. Complete customer UAT and a witnessed full-appliance backup/restore exercise before applying the capability to a live OVA.

The broader release blockers remain tracked separately: [#3 PNG payroll statutory review](https://github.com/cndrihX/ANERP/issues/3), [#4 GST/Section 65A and IRC filing evidence](https://github.com/cndrihX/ANERP/issues/4), [#5 independent penetration test and customer UAT](https://github.com/cndrihX/ANERP/issues/5), and [#6 witnessed OVA recovery and opening-balance reconciliation](https://github.com/cndrihX/ANERP/issues/6).

## UI notes

The Blade page uses existing Tailwind utility classes, white cards, slate surfaces, blue actions, rounded corners and subtle shadows. The canvas is an isolated SVG/DOM implementation; it does not add a separate frontend build toolchain or change global styles. The canvas supports nested drill-down (Company → site/branch → warehouse or department; department → sub-department/employee/role; employee → linked user/assigned nodes), breadcrumbs/back navigation, SVG relationships, drag/zoom, a node inspector and a visible `⋮` actions menu plus right-click context menu. Node click selection updates the inspector without replacing the canvas, preserving double-click drill-down.

## RLS and tenant background context

Migration `2026_12_13_000097_add_org_multi_role_workflows_and_rls.php` enables and forces PostgreSQL RLS on existing company-owned tables that expose `company_id`, with a branch predicate where `branch_id` exists. Migration `000098` applies a corresponding company policy to `company_org_escalation_events`. Non-PostgreSQL drivers (including SQLite CI tests) skip PostgreSQL policy SQL. RLS enforcement requires a database role that does not own/bypass policies or have `BYPASSRLS`.

`companies` and `company_user` are deliberate bootstrap-table exemptions: company selection/registration and invitation/membership discovery happen before a selected tenant GUC can be installed. Laravel limits the discovery query to the authenticated user and active membership/company; `EnsureCompanyAccess`, the company authorizer and branch middleware remain authoritative for the selected tenant. These tables are not described as RLS-protected.

Tenant-aware console work audited for Phase 2 uses `runForCompany()`: the escalation runner, notification-delivery retry, overdue customer reminders and per-company backup-retention-setting reads in database maintenance. The backup appliance operation itself is global. No application `app/Jobs` classes or queued listener paths were present in the audited repository tree at the Phase 2 review; any future tenant-scoped queue job must establish and clear RLS context per tenant.
