## Notification delivery evidence

Each company-scoped in-app notification records separate email and SMS channel outcomes. The notification inbox shows whether each channel was accepted by its configured transport, skipped because it was disabled or no recipient address/phone was available, or failed.

- **Email accepted** means the configured Laravel mail transport accepted the send call. It is not a confirmed mailbox delivery receipt.
- **SMS accepted** means the configured HTTPS SMS gateway returned a successful response. It is not a confirmed handset delivery receipt.
- **Failed** outcomes are recorded with a sanitised error summary. Credentials and raw provider response bodies are not stored in the notification record.
- **Skipped** means no send was attempted for that channel. Configure a company SMTP profile and, where required, an HTTPS SMS gateway plus an employee phone number.

The first email and SMS attempts run when the notification is created. Transient failures are retried by the scheduler with increasing delays (2, 5, 15 and 60 minutes), up to five attempts per channel; after the fifth failure the channel is marked **permanently_failed**. Retry attempts are claimed under a database lock so overlapping scheduler executions do not intentionally send the same pending attempt twice.

For providers that support delivery callbacks, configure a random delivery-receipt HMAC secret in Company Admin → System & appliance settings. The callback URL is displayed beside the setting. The provider must POST the exact JSON body with `channel`, `message_id` and `status` (`delivered`, `failed`, `bounced` or `undelivered`) and include the lowercase HMAC-SHA256 digest in `X-ANERP-Signature`. The callback is rate-limited and rejects invalid signatures. Provider-specific callback payloads require an adapter to this generic contract.

**Accepted** means the SMTP transport or SMS gateway accepted the message request. Only a signed provider receipt changes the channel to **delivered**. The OVA does not claim that acceptance alone proves delivery. Confirm final delivery using provider message logs during the real OVA acceptance test.

# Company Administration, Audit and Approval Operations

This guide covers the local Company Admin controls in the ANERP OVA. It applies to the Laravel ERP running inside the customer's VMware ESXi appliance. It does not describe the separate ANERP Web Platform or grant access to another company's local database.

## 1. Local sign-in and account provisioning

The OVA has one local ERP sign-in page: **/login**. All local company users use the same sign-in route; their active company membership and assigned role determine their access. There is no public self-service registration route.

A Company Owner or a delegated administrator with the required user-management permissions provisions accounts from **Company access** (**/company/users**). The administrator selects the company role and, where applicable, a branch before creating the account. New users receive a time-limited password setup link through the company's configured SMTP profile. Existing global users can be added to a company without creating a second login.

Password recovery uses **Forgot password** (**/forgot-password**) and the time-limited reset route (**/reset-password/{token}**). The system does not reveal whether an email belongs to a local account. Password reset requires at least 14 characters and invalidates active database sessions. If a login belongs to multiple companies, ANERP uses a unique sender-domain match or identical SMTP profiles. It will not arbitrarily choose between different company SMTP servers; an administrator must resolve ambiguous mail settings.

Recommended first setup:
1. Complete the licensed bootstrap and create the first local Company Owner.
2. Configure the company's SMTP profile and send a test email.
3. Create staff accounts, assign their roles and branch scopes.
4. Configure CRUD grants and approval policies before enabling transactional access.
5. Verify MFA, backup schedules and recovery contacts before production use.

## 2. Role designer and independent CRUD grants

Open **Company access → Roles & module access** (**/company/roles**). Roles belong to the active company. The designer shows registered modules and submodules; it does not invent application routes.

Each executable submodule has four independent permissions:

| Permission | Allows |
|---|---|
| Read | Open the submodule and read permitted data. |
| Create | Create a new record in the submodule. |
| Update | Change an existing record in the submodule. |
| Delete | Delete an existing record in the submodule. |

For example, an HR Employee Viewer can receive only **crud.hr.people.read**. An HR Employee Clerk can receive **crud.hr.people.read** and **crud.hr.people.create** without Update or Delete. Another role can receive Read + Update without Create or Delete. Audit submodules are read-only and expose Read only.

To configure a role:
1. Open Company access, then Roles & module access.
2. Create a named role or select an existing company role.
3. Expand the required module and submodule.
4. Enable only the Read/Create/Update/Delete boxes required by the job.
5. Save the role and assign it to the intended company member.
6. Test the actual route and operation as that user; hiding a navigation item is not a security boundary.

Legacy module permissions are converted to conservative CRUD defaults when the company role catalogue is first materialised. Existing roles never receive Delete automatically. Owner and Administrator security profiles remain protected. A role manager may delegate only permissions already held by that manager. Company-wide settings, system operations, Audit scope and approval authority remain role-controlled and are not additive per-user overrides.

Company administrators may also use per-user overrides for ordinary day-to-day permissions. Explicit denies take precedence over ordinary grants. Scoped Audit permissions, approval powers, security/system controls and company-wide administration must be assigned through roles, not user-level overrides.

A role can grant only permissions registered in the executable module catalogue and enforced by Laravel route middleware. A developer must add the page/controller, route, module/submodule mapping and permission before a new software function can be granted.

## 3. Separate Audit & Investigations module

The **Audit & Investigations** module (**/audit**) is separate from the full Company Admin history (**/company/audit**).

- Owner and Administrator retain complete company audit visibility.
- Audit employees receive the separate Audit navigation and only the departments granted by their Audit role.
- Audit roles are read-only; they cannot create, edit or delete source business records.
- Every Audit query is restricted to the active company and selected permitted department.

Independent audit scopes are Finance, HR, Payroll, Sales, Inventory, Procurement, Users, System and Reports.

Built-in profiles are starting points:
- Audit HOD is intended for broad departmental oversight.
- Audit Manager receives a narrower set of departments.
- Audit Staff receives limited scopes.
- Owners can customise these roles or create a separate role for a particular audit team.

To grant access, edit or create the employee's role and enable only the required **audit.view.<scope>** permissions. For example, **audit.view.hr** grants HR audit visibility; it does not grant Finance or Payroll audit access. Do not give an Audit Staff member the Company Admin role simply to reach Audit.

Audit events include actor account, role at the time, company/branch attribution, route, operation, outcome, timestamp, IP address and redacted request context. Protected module reads and mutations are recorded. Where a route binds a tenant-owned Eloquent model, the middleware captures a redacted before snapshot and re-reads the model for after evidence. For routes that use scalar IDs or do not expose a tenant-owned bound model, the log records the target reference and redacted operation payload instead; it is not a full row-level snapshot of every database table.

Audit data is append-only at the database level. Passwords, tokens, MFA material, payment security codes, salary, bank details, tax identifiers and health/identity fields are redacted. Audit evidence does not replace accounting subledgers, source documents or an independently governed WORM archive.

To investigate:
1. Open Audit & Investigations.
2. Select a department assigned to your Audit role.
3. Filter by actor, role-at-time, action, outcome, record ID and date range, or search event/route details.
4. Expand Before snapshot and Redacted operation details.
5. Record the audit event ID and preserve supporting documents under company investigation policy.

Audit-page access itself is attributed to the System scope. This makes access to audit evidence traceable without recursively writing those events into the department being investigated.

## 4. Department approval policies

Open **Company Administration → Approval workflows** (**/company/approval-policies**). Policies are company-specific and configured independently for each supported module, submodule and Create/Update/Delete operation.

The current approval middleware covers Finance, HR, Payroll, Sales, Inventory and Procurement. Read operations are not queued.

For every operation configure:
- **Require approval** — when enabled, a staff/manager operation is staged rather than applied.
- **Approver / HOD roles** — roles allowed to review that operation. The role must have the corresponding **approval.manage.<module>** permission.
- **Roles allowed to act directly** — roles that may execute the operation without an approval queue. Owner and Administrator are direct-action roles by default. A manager may be added when company policy permits direct execution.

A policy does not grant CRUD rights. The submitting employee must already have the operation's CRUD permission. Approval authority is a separate grant. A user cannot approve their own request.

The initial policy defaults avoid wrapping draft/request creation in a second approval queue when the submodule already has a native HOD workflow: journal creation remains a draft until finance posting, leave submission remains pending until the leave decision, payroll runs are drafts until payroll approval, sales orders await their sales approval, purchase orders await PO approval, and stock counts await count approval. These Create rules can be changed by Company Admin. Employee master-data Create/Update/Delete remains separately approval-gated by default. Native state-transition endpoints (post, approve, submit, receive, dispatch, reconcile, cancel, reverse and similar actions) continue through their dedicated module authorization and approval logic; the generic CRUD queue does not intercept those routes and create a second approval request.

### Example: HR employee updates

1. Give HR Staff **crud.hr.people.read** only, so staff can view employee records but cannot edit them.
2. Give the HR Manager Read, Create and Update for Employee Records.
3. Configure the HR Employee Records Update policy to require approval and select the HR HOD role.
4. Do not add HR Manager to the direct-action roles for that operation.
5. The HR Manager's update is saved as a pending approval request. The employee record remains unchanged.
6. The HOD receives an in-app notification and an email attempt. SMS is sent only when an HTTPS SMS endpoint, token, enabled setting and linked employee mobile number are configured.
7. The HOD reviews the submitted data and any staged attachments, then approves or rejects.
8. Approval replays the original operation as the submitting user. CRUD permission is checked again. The business write and approval result are committed transactionally; failed database execution is rolled back and the request is marked execution_failed.
9. The initiator receives the decision notification.

Managers can be granted direct Create, Update or Delete authority per submodule/action by adding their role to the direct-action list. This does not grant CRUD rights. Do not add a manager as an approver unless the role has the matching module approval permission.

### Files attached to approval requests

When a protected operation includes file uploads, the approval middleware stages them encrypted in private persistent storage. Current limits are 10 files per request, 25 MiB per file and 50 MiB total. The request owner and assigned approvers can download the staged evidence while the request is pending or execution has failed. When approved, the original controller receives temporary UploadedFile objects and can run its normal validation/storage logic. Temporary plaintext files are removed after replay. Staged files are removed after successful execution, rejection or cancellation; failed requests retain encrypted evidence for retry.

Approval notifications are persisted in the dashboard inbox. Email depends on working SMTP settings. SMS uses a generic HTTPS JSON contract with fields **to**, **from** and **message**, plus an optional Bearer token. Providers with a different request contract need an adapter.

### Transaction and reversal safeguards

- A pending operation is not applied to its business table.
- Database execution is wrapped in a transaction. If the operation fails inside that transaction, database changes roll back.
- Failed, rejected and cancelled requests remain visible in approval/audit history.
- Guarded automatic reversal currently supports HR Employee Record create/update/deactivation snapshots and **Inventory product/warehouse master-data updates** where the original and approved after-state are available and no later change has been made. Inventory reversal compares the current full captured state with the approved after-snapshot while holding a row lock; any difference or redacted/missing snapshot blocks reversal.
- Inventory product and warehouse editing is available through the Update CRUD permission and is approval-gated for roles not listed in the direct-action policy. The approval replay captures the before/after model evidence used by guarded reversal.
- Financial postings, stock movements, payroll runs, sales/dispatch state transitions, procurement receipts and other ledger-affecting operations must use their module-specific compensating/reversal workflows. ANERP must not perform a blind row restore that bypasses journal, GST, payroll or stock-ledger invariants.
- A database transaction cannot undo an external message or third-party API side effect already completed. Actions that call external systems need idempotency keys, an outbox/retry pattern or a purpose-built compensation process before being placed behind approval.

## 5. User resignation, archival and deletion

When an employee leaves:
1. Open the member's Company access record.
2. Use **Resign role** to snapshot the former role, set the membership to inactive former_employee and remove the user's direct overrides.
3. Check pending approval work and ensure another active approver exists before resigning the last assigned HOD.
4. Select Delete account only after role resignation. The deletion flow refuses active memberships and accounts with remaining memberships in other companies.
5. ANERP archives tenant-scoped records associated with the user and linked HR employee IDs before removing the login. The archive is compressed, encrypted with the OVA application key and checksummed. The employee master record and payroll history are retained; the login link is removed.
6. Open **Company access → Account archives** to verify the archive filename, SHA-256, destination and record counts. Download only the encrypted archive for approved off-host retention.
7. To recover an accidentally offboarded account, enter the exact confirmation text **RESTORE ACCOUNT <email>** on that archive row. The OVA rechecks the file checksum, authenticates/decompresses the archive and restores supported company records. Existing rows are re-linked only if they still point to the old login or are unassigned; records now assigned to another user are not taken over. A missing table, invalid primary key, company mismatch, checksum failure or conflicting login causes restoration to fail safely.
8. The restored login is recreated with a new user ID, a random unknown password and an active **Former Employee** role with no operational permissions. A time-limited password recovery link is attempted through that company's SMTP profile. A Company Owner/Admin must explicitly assign a new role before the person can use ERP modules. The restore summary and actor are recorded in Company Admin audit history.

The archive destination is selected in System & appliance settings. Internal archives use **storage/app/private/account-archives**. External archives require an operator-mounted writable directory configured using **ANERP_ARCHIVE_HOST_PATH**; container UID 33 (www-data) needs write access. If the archive cannot be written, deletion is stopped and the login remains.

The archive service has per-table, aggregate row and 256 MiB encrypted archive limits. Oversized accounts must use the full verified database backup and an assisted offboarding procedure; do not weaken the limits or report a partial archive as complete. Other-company memberships must be offboarded in each company before the global login can be deleted.

## 6. Company system and appliance settings

Open **Company Administration → System & appliance settings** (**/company/system-settings**). Access is company-wide; branch-restricted users cannot open these controls. Role grants are separate for viewing settings, changing settings and using each system operation.

### SMTP / outgoing email

Configure SMTP host, port, TLS/SSL mode, username, password, sender email and sender name. The password is encrypted at rest and is never returned to the settings form. Use Test SMTP delivery before staff provisioning or recovery. Company SMTP settings apply to password setup, password recovery and outgoing company notifications.

### Guest IP, DNS, gateway and hostname

The settings screen stores the intended guest interface, static IP, CIDR prefix, gateway, primary/secondary DNS and hostname. Saving the form does not silently change the network of the VM currently hosting the administrator session.

After saving a complete profile, a role with **system.network.configure** can download the guest configuration script. Run it with sudo at the Ubuntu VM console. The script backs up /etc/netplan, validates the configuration and uses netplan try with a 120-second confirmation window. Keep the console open and confirm the new IP, route and DNS. If not confirmed, the prior Netplan configuration is restored. This changes the OVA guest OS only; ESXi/vCenter port groups, physical switches, firewalls and upstream DNS must be configured separately.

### Time zone and NTP

Choose the company's application timezone and approved NTP/pool servers. The downloadable host configuration script applies the timezone and configures chrony when NTP is enabled. Verify chrony tracking and source state from the Ubuntu guest after applying it. The OVA UI stores a host-configuration plan; it does not claim NTP is synchronised merely because settings were saved.

### Licence settings

The screen displays the locally verified signed entitlement, company and expiry. Revalidate with licensing server requests an immediate central check when **system.license.revalidate** is granted and the licensing service is reachable. A signed entitlement cannot be edited or bypassed on the appliance. Use the authorised central licence and renewal process. Offline validation does not modify the signed entitlement.

### Operations available to authorised Company Admin roles

| Operation | Permission | Behavior |
|---|---|---|
| Manual database backup | system.backup.run | Creates and verifies a PostgreSQL custom-format dump. |
| Restore database | system.database.restore | Requires the exact RESTORE plus company name confirmation, creates a pre-restore safety backup and restores in a single database transaction. |
| Repair / reindex | system.database.repair | Requires REPAIR plus company name, creates a safety backup, runs REINDEX DATABASE and VACUUM ANALYZE. This is maintenance, not forensic disk/database recovery. |
| Clear application cache | system.cache.clear | Runs Laravel optimize:clear for application/config/route/event/view caches. |
| DNS and ping test | system.network.diagnostics | Resolves a host with getent ahosts and sends three ICMP echo requests from the OVA app container. |
| Download guest network/NTP script | system.network.configure | Generates a root-run guest configuration script; the operator applies it at the VM console. |
| View schedule | system.scheduler.view | Lists registered Laravel scheduled jobs and shows the scheduler's shared-volume heartbeat. A fresh heartbeat shows the scheduler loop is active, not that a particular business job succeeded. |
| View system logs | system.logs.view | Lists application .log files plus bounded, read-only Docker/host service snapshots produced by the root-run guest timer. |
| Licence revalidation | system.license.revalidate | Calls the central signed-licensing service for an immediate check. |

## 7. Scheduled midnight backup and maintenance

The Compose deployment runs a dedicated scheduler service using php artisan schedule:work. The current schedule uses Papua New Guinea time (Pacific/Port_Moresby):

| PNG time | Scheduled command | Purpose |
|---|---|---|
| 00:00 | anerp:database-backup --reason="midnight scheduled backup" | Creates and verifies the nightly PostgreSQL custom-format dump. |
| 00:20 | anerp:database-maintenance | Requires a verified backup created on the current PNG business date, then runs VACUUM ANALYZE and prunes expired database dumps according to configured retention days. |

Both jobs use withoutOverlapping. The maintenance command fails closed when today's verified backup is missing; it does not prune backups or continue maintenance in that case.

Company Admin can view the registered jobs and shared-volume heartbeat from View cron / schedule. The System logs page shows Laravel logs plus host snapshots created by the root-run timer; the application container has no Docker socket or root access. To verify that the jobs actually execute, inspect the Docker Compose scheduler container and logs from the Ubuntu guest:

    docker compose ps scheduler
    docker compose logs --since=24h scheduler
    docker compose exec -T scheduler php artisan schedule:list

schedule:list shows the registered timetable. Container state and scheduler logs are required to verify execution. The nightly database dump is stored under the persistent application storage volume at **storage/app/private/backups**. Set a retention period from 1 to 365 days in System settings. Keep independent encrypted copies away from the ESXi datastore; an ESXi snapshot on the same datastore is not an off-host backup.

The current automatic schedule protects the PostgreSQL database. It does not guarantee backup of the Ubuntu guest configuration, Docker image cache, external archive mount, user-uploaded files or deployment .env. Include those items in the organisation's off-host backup process where required.

## 8. Backup/restore verification and operational safety

- Only backups that pass pg_restore --list verification appear in the selectable restore list.
- Restore creates a separate pre-restore backup first. PostgreSQL restore uses --single-transaction and --exit-on-error. A failed restore rolls back its database transaction and retains the pre-restore safety backup.
- Repair creates its own safety backup first. Reindexing may lock database objects and should be done during an approved maintenance window.
- Cache clearing does not change business records, but may briefly affect application performance while caches are rebuilt.
- Ping tests originate from the application container. Successful ICMP does not prove SMTP, licence, web, VPN, ESXi management or every ERP integration is healthy.
- System logs may contain operational context. Access should be limited to roles that need it and exported evidence handled under company data-retention policy.
- Test restore in an isolated environment and record actual RPO, RTO, validation results and approver sign-off. ANERP makes no RPO/RTO guarantee until the business has measured and accepted them.

## 9. Release and operational acceptance checklist

Before a production OVA release, test the complete installation on the intended ESXi host and document VM hardware, network/port group, storage persistence, CPU/RAM, boot mode and console recovery path. Verify:

- initial licence activation, revalidation, expiry and offline behavior;
- single OVA login, account provisioning, password setup and recovery through the customer's SMTP server;
- owner/admin and scoped administrator delegation, CRUD isolation and branch/tenant boundaries;
- Audit scope isolation, protected read/mutation logging, redaction and before/after evidence;
- manager-to-HOD approval, file attachments, self-approval protection, failed execution rollback, notification delivery and module-specific reversals;
- scheduler operation, verified backup, off-host copy, isolated restore drill and recovery objectives;
- network rollback, DNS and NTP synchronization;
- PNG payroll, GST/statutory configuration, finance/inventory posting and EFTPOS provider certification.

Do not mark the appliance production-ready solely because a Vercel preview or application-container build is READY. A real ESXi import/boot, database restore and network rollback drill must be observed on the target appliance.
