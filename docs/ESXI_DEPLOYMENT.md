# ESXi deployment and appliance export

## Product deployment boundary

The production ANERP ERP is on-premises only and is delivered as an OVA for the customer's own VMware ESXi environment. ANERP does not currently provide a hosted/cloud ERP service; a cloud edition is planned for a future release. The online website's `/dashboard` is only an isolated read-only product evaluation using synthetic data. The separate customer portal at `/portal` handles OVA licensing, payment and support workflows; it does not host the customer's ERP records. Platform administration is separate at `/platform`.


## Target environment

Target VMware ESXi 7.0 or newer. The current host has 128 GB physical RAM. Initial ANERP VM sizing: 16 vCPU, 48 GB RAM, 1 TB thin-provisioned virtual disk on SSD-backed datastore, and one server-VLAN vNIC. This is a starting allocation; validate CPU readiness, storage latency, actual concurrent-user load and the other VMs on the host before production sizing. Keep the PostgreSQL and Redis services on the private Docker network.

Use Ubuntu Server 24.04 LTS as the guest OS. Install a supported Docker Engine release and Compose v2. Set guest CPU/memory reservations only after measuring host contention. Use a current ESXi-compatible virtual hardware level supported by the actual target host; do not assume an export created on one host will import unchanged to every ESXi 7.x/8.x build.

## Clean install

1. Provision the VM and configure a static address or DHCP reservation, DNS, NTP and the intended server VLAN.
2. Install Ubuntu security updates, Docker Engine and Compose v2.
3. Clone/copy ANERP and run `./deploy/bootstrap.sh`. The bootstrap process retrieves the current legal documents, requires acceptance and validates the company-wide subscription online before starting the application/database services.
4. After migrations, the bootstrap script creates the licensed company, its initial operating location and first Company Admin. Follow its prompts; do not run `anerp:install-admin` a second time.
5. Confirm all four services are healthy/running with `docker compose ps`; inspect app, Nginx, PostgreSQL and Redis logs.
6. Confirm the Laravel application responds on the trusted LAN and that data survives container recreation.
7. Back up the database, storage volume and `.env`/APP_KEY securely; perform a restore test before production.

The bootstrap script is repeatable: it preserves an existing `.env` and existing non-placeholder database password, generates an APP_KEY only when missing, and applies migrations. Do not run `php artisan key:generate` again on a live installation because rotating the key can invalidate encrypted data and sessions.

## Isolated ANERP QA company and acceptance sequence

Use a dedicated, licensed QA installation. Never re-use a production database, production SMTP mailbox, live payroll identity, or production network segment.

### First boot and company profile

During the first-run `anerp:install-admin` prompts, use the following non-production identifiers:

| Item | QA value |
|---|---|
| Company name | `ANERP QA Test Company` |
| First branch | `Lae QA Branch` |
| Branch code | `LAE-QA` |
| Branch location | `Lae` |
| Company reference | `ANERP-QA-2026` |
| Records | Synthetic records only, each prefixed `QA-` |

The licence must be a valid test entitlement issued by the ANERP licensing service. Do not set `ANERP_LICENSE_TEST_MODE=true` on a real appliance; that switch is restricted to the `APP_ENV=testing` CI fixture. Record the licence ID and expiry in the QA handover, but never put the signed licence secret or activation credential into this repository.

Create unique test mailboxes on a controlled domain for the Owner, Finance, HR, Payroll, Procurement, Warehouse and Audit test users. Configure a sandbox SMTP transport and an SMS provider sandbox; use provider test destinations only. Do not use real employee email addresses, bank details, tax identifiers, payroll amounts or customer data.

### Test identities and role setup

Create individual accounts through Company Administration; do not share the initial Owner account for all tests. Assign one account to each role being tested:

- Company Owner and scoped Company Admin.
- IT Manager.
- Audit HOD, Audit Manager and Audit Staff.
- Finance HOD and Finance Staff/Accountant.
- HR HOD and HR Staff.
- Payroll HOD and Payroll Staff.
- Procurement HOD and Procurement Staff.
- Warehouse HOD and Warehouse Staff.
- Sales Approver/RSM and Sales Staff.
- A view-only user and a user with branch-restricted membership.

Give each account a separate controlled mailbox and test phone number. Confirm users see only their assigned company, branch, module and audit scopes. Keep the Owner credentials in the organisation's secure password vault and rotate the bootstrap password after the first successful sign-in.

### Feature acceptance transactions

Run the following in the QA company and record the actor, role-at-time, status and evidence reference for each result.

1. **CRUD authorization:** for Products, Warehouses, Stock Movements, Purchase Orders, Supplier Invoices, Employees, Leave, Payroll, Sales Orders, Customers and Reports, test Read/Create/Update/Delete independently. Repeat with the relevant role denied each operation. Confirm a legacy Read grant does not imply Delete, branch-limited users cannot read another branch, and guessed cross-company record IDs return 404/403.
2. **Approval routing:** submit an employee update and a product/warehouse master-data update as staff. Verify the business record remains unchanged while pending; confirm the authorised HOD sees the inbox, the initiator cannot approve their own request, and the approval replays once. Reject a separate request and confirm no write occurs.
3. **Guarded reversal:** reverse an approved Product or Warehouse master-data update while it still matches its captured after-state; confirm original values return and both decision and reversal are auditable. Then approve a second update, make a later legitimate edit, and confirm reversal is refused with HTTP 409 without overwriting the later edit. For journals, payments, payroll runs, stock movements, dispatches and receipts, verify the native compensating/reversal workflow is used instead of generic row restoration.
4. **Department Audit:** create synthetic events in Finance, HR, Payroll, Sales, Inventory, Procurement, Users, System and Reports. Sign in with each Audit profile. Confirm Audit Staff cannot open unassigned finance/HR/payroll pages, Audit Manager sees only its assigned scopes, Audit HOD sees all configured scopes, and user-level permission overrides cannot widen an audit scope. Check actor, role-at-time, action, outcome, before/after, filters, export and redaction.
5. **Notification delivery:** send one approval-required and one approval-decision notification per role. Simulate sandbox SMTP/SMS transient failures, allow the scheduler to retry at 2/5/15/60 minute intervals, and verify terminal failure after five attempts. Send signed provider receipts and verify only a valid HMAC changes the channel to delivered; invalid signatures, unknown message IDs and unsupported payloads must be rejected. Confirm a failed notification never changes the ERP transaction result.
6. **Offboarding and recovery:** resign a QA employee's role, delete the global login only after archive creation, verify encrypted archive metadata and SHA-256, and confirm the employee/payroll history remains. Tamper with a copied archive and verify restore is blocked. Restore the untampered archive into the same QA company using the typed confirmation; confirm related employee records link to the new user ID, the restored login has the zero-permission Former Employee role, and operational access returns only after an Owner/Admin explicitly assigns a new role.
7. **Company Admin and host operations:** configure the QA SMTP profile, hostname/network plan, DNS and NTP. Use VM console access and a maintenance window for guest-network changes; verify Netplan/hostname/timezone/chrony rollback on a deliberate failed test. Confirm scheduler heartbeat freshness, the midnight database backup, 00:20 maintenance ordering, host/Docker log snapshot freshness, bounded log display and read-only file permissions.
8. **Backup/restore:** create a verified PostgreSQL dump and restore it into a separate disposable QA restore database. Check migrations, row counts and representative ledgers. Never restore over the active QA database as a test. Verify a pre-restore safety snapshot is retained and delete only the disposable restore target after evidence is captured.
9. **PNG business workflows:** with synthetic data, exercise inventory valuation, landed-cost allocation, supplier and customer credit notes, PNG GST/withholding, Section 65A supplier notices, payroll statutory calculations, payroll journals, customer receipts/refunds, POS till reconciliation and reports. Have a PNG finance/payroll specialist review statutory assumptions before any production use.

### Evidence and sign-off

Store a dated QA acceptance pack containing the OVA file name and SHA-256, ESXi/vCenter version, guest OS/Docker versions, VM hardware/network mapping, licence reference, migration status, test result matrix, screenshots/log excerpts, backup/restore evidence, failed-test remediation and two-person business sign-off. Redact credentials, personal information and live financial identifiers from evidence. A test marked blocked is not a pass.

## Upgrade and rollback preparation

Use `deploy/upgrade.sh` for reviewed application upgrades. It creates a PostgreSQL custom-format dump, a compressed copy of the persistent storage volume and a restricted-permission `.env` copy before enabling maintenance mode, rebuilding app/web images and applying migrations. Retain these backups off-host. A failed migration does not automatically restore the database: follow the backup/restore runbook and restore into a verified recovery target before reopening production traffic. CI exercises a fresh install, a second idempotent bootstrap (APP_KEY and database password must remain unchanged), an upgrade, PostgreSQL custom-dump readability, storage archive integrity and `.env` file permissions. A fault-injection test also forces a migration failure and verifies that the pre-upgrade backups remain present and Laravel maintenance mode is cleared. CI also restores the PostgreSQL dump into a fresh isolated database, checks the restored migrations table, extracts the storage archive into a clean directory and compares the saved .env byte-for-byte. This proves the generated backup artifacts can be restored in a disposable test environment; it does not automatically reverse a partially applied database migration or prove a production restore on the target ESXi guest. A witnessed target-host rollback/restore drill remains a release gate.

## OVA export and import verification

The repository supplies `deploy/export-esxi-ova.sh`, which uses VMware govmomi `govc` to export an already-installed, powered-off and validated ESXi VM as OVF files, packages the descriptor and disks into an OVA, validates the tar archive and writes a SHA-256 checksum. It does not create a VM or install the guest OS from source; it packages an existing VM after its first licensed installation. CI runs shell syntax checks and a mock-`govc` packaging test that verifies the OVA archive and checksum. That test validates packaging logic only; it does not emulate VMware hardware compatibility, VM export fidelity or a real ESXi import.

Required environment variables: `GOVC_URL`, `GOVC_USERNAME`, `GOVC_PASSWORD` and `ANERP_ESXI_VM`. Run the script from an authorized machine with network access to ESXi/vCenter and the `govc` binary installed. The account needs permission to inspect and export the selected VM. Use a dedicated least-privilege account and a secure secret manager; do not put passwords in repository files, command-line arguments or CI logs.

### Controlled test import

Use an isolated ESXi/vCenter inventory, a dedicated test datastore, a test resource pool and a non-production port group. Do not map the OVA NIC to the production server VLAN during first-boot validation.

1. Install `govc` on an authorised operator workstation and configure `GOVC_URL`, `GOVC_USERNAME`, `GOVC_PASSWORD` and certificate trust (`GOVC_TLS_CA_CERTS` or `GOVC_TLS_KNOWN_HOSTS`). Keep the password in a secret manager, not in repository files or shell history.
2. Verify the export: `sha256sum -c <vm-name>.ova.sha256`.
3. Generate an OVF deployment specification: `govc import.spec <vm-name>.ova > import-options.json`. Review the `NetworkMapping` and map the appliance NIC to the isolated test port group. Do not continue with an unreviewed default mapping.
4. Set `ANERP_TEST_OVA`, `ANERP_ESXI_VM_NAME=ANERP-TEST-<unique>`, `ANERP_ESXI_DATASTORE`, `ANERP_ESXI_RESOURCE_POOL`, `ANERP_ESXI_IMPORT_OPTIONS`, and type `ANERP_ESXI_IMPORT_CONFIRMATION="IMPORT AND POWER ON <exact VM name>"`.
5. Run `sudo -E bash deploy/import-esxi-test-ova.sh` from the authorised workstation. The script verifies the adjacent SHA-256 manifest, tests ESXi connectivity/datastore/resource pool, refuses an existing VM name and accepts only the `ANERP-TEST-*` prefix. It imports using the reviewed options file, powers on the VM and optionally waits for `ANERP_TEST_VM_URL/up`.
6. On the guest console, confirm the static test IP, DNS and NTP; check Docker Compose services and the HTTP health route before creating the test company.

The import script is an explicit operator action. It stores no ESXi credentials, never overwrites an existing VM and does not select a production network automatically. CI runs it against a mock `govc` binary to check checksum validation, argument handling, name/confirmation safeguards and import/power-on flow; this does not prove a real ESXi import.

After export, import the OVA into a separate non-production inventory. Verify:
- OVF descriptor and disk checksums, guest hardware compatibility and firmware/boot.
- Network port-group mapping, static/DHCP configuration, DNS and NTP.
- Container startup, database migration status, HTTP health and log output.
- Persistent data after VM reboot and container recreation.
- Backup, restore, and recovery of `.env` and APP_KEY.
- Notification email/SMS retry outcomes, signed delivery receipts and provider message logs.
- Employee offboarding archive export, checksum block, restricted restoration, role reassignment and related employee-record linkage.
- Approval stage/replay/reversal on product and warehouse master data, including refusal where a later update has occurred; ledger-affecting transactions use native compensating workflows.
- System log snapshot freshness, host/Docker journal visibility and least-privilege file permissions.
- Resource utilization under representative test load.

Do not claim an OVA build/import is complete until these steps have been executed and the artifact/checksum plus import test evidence have been recorded. No host credentials or target ESXi/vCenter access were supplied for this repository work, so a real ESXi export/import cannot be executed from CI alone. The 128 GB host's 16-vCPU/48-GB/1-TB profile is a documented starting point, not a validated final sizing. Phase 1 cannot be signed off until the target-host import, persistence, backup/restore, rollback and representative-load drills are completed and their evidence is recorded.

## Production hardening gates

Before live use: HTTPS, firewall/VPN, restricted management access, MFA and role controls, SMTP, monitoring/alerting, encrypted off-host backups, witnessed restore, RPO/RTO validation, penetration testing, statutory/accounting/payroll review and signed business UAT. Do not expose PostgreSQL or Redis directly.
