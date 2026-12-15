# Oracle Cloud deployment and staging runbook

## Current replacement VM deployment target

The replacement Oracle VM preflighted on 2026-12-14 is Rocky Linux 9.6, x86_64,
2 vCPU, 7.5 GiB RAM and a 49 GiB root filesystem (about 43 GiB free at the
preflight). The earlier 764 MiB staging-VM warning below describes the retired
machine, not this replacement.

The manual `.github/workflows/oracle-runtime-bootstrap.yml` workflow is the
controlled runtime-preparation path. It transfers an immutable commit release,
then uses the administrator SSH identity to prepare explicit persistent host
paths, start only PostgreSQL 17 and Redis, verify database authentication and
health, create a local verified PostgreSQL backup, perform an isolated restore
smoke test, enable a daily local backup timer, and build the app/web images.

The preparation workflow intentionally does **not**:
- activate the ANERP subscription or accept legal documents;
- run database migrations or create a company/administrator;
- start the app, worker, scheduler or web containers;
- open OCI ingress, change firewalld, set DNS or configure TLS;
- claim an off-host backup.

### Persistent paths on the replacement VM

| Purpose | Host path |
|---|---|
| PostgreSQL 17 data | `/var/lib/anerp/postgres` |
| Redis AOF data | `/var/lib/anerp/redis` |
| Laravel storage, uploads and private backups | `/opt/anerp/shared/storage` |
| Account archives | `/opt/anerp/shared/account-archives` |
| Read-only host log snapshots | `/opt/anerp/logs/host-snapshots` |
| Local PostgreSQL backups | `/opt/anerp/backups/postgres` |
| Protected Laravel/database environment | `/opt/anerp/.env` (root:root, mode 0600) |

The Oracle Compose overlay backs Compose named volumes with these host paths.
PostgreSQL and Redis have health checks and are not published on host ports.
The local backup timer runs at 16:15 UTC (02:15 Pacific/Port_Moresby) and keeps
30 days of root-only PostgreSQL dumps with SHA-256 sidecars. A backup is checked
with `pg_restore --list`; preparation restores the initial backup into a
disposable isolated PostgreSQL container as a smoke test.

**Storage limitation:** these directories are on the replacement VM's boot
volume. They survive container replacement and release upgrades, but they are
not an independent block volume or off-host disaster-recovery copy. Configure
a separately mounted backup destination and an age encryption recipient before
enabling the encrypted whole-appliance backup timer. Keep the age private
identity outside the VM.

### Application activation gates

The app image can be built without provisioning customer data. Starting the app
requires a valid central ANERP subscription, accepted current legal documents,
and company/initial administrator setup. Do not set
`ANERP_LICENSE_TEST_MODE=true` outside an isolated CI/testing environment.
Before publishing the web container, set a real `APP_URL`, configure HTTPS/TLS,
review OCI security lists/NSGs and the guest firewall, and verify application
health externally. SMTP/SMS and any payment/EFTPOS integrations require their
own credentials and acceptance tests.

Keep the old Oracle VM running until the replacement has passed application
smoke tests, verified encrypted off-host backups, a tested full recovery, and
the agreed cutover checks.

## Existing release delivery and pointer control

Workflow: `.github/workflows/oracle-release-delivery.yml`.

The `deliver` operation creates an immutable source archive, transfers it over
pinned SSH, verifies its SHA-256 and stores it at
`/opt/anerp/releases/<12-character-commit>`. The `activate` and `rollback`
operations change `current` and `previous` symlinks only. They do not start
services, run migrations or provision licences.

## Read-only preflights

- `.github/workflows/oracle-ssh-preflight.yml`: administrator SSH, host and capacity.
- `.github/workflows/oracle-deploy-preflight.yml`: restricted deployment identity and release-directory write access.
- `.github/workflows/oracle-database-storage-audit.yml`: read-only service, database, bind-mount and volume inventory.

Passing a preflight is not application acceptance or recovery evidence.


## Replacement VM off-host backup — remaining setup gate

The replacement VM has a verified PostgreSQL-only boot-volume backup. That is
not an independent recovery copy. The encrypted whole-appliance backup is prepared
but intentionally remains disabled until a separate Oracle Block Volume is mounted
and an age public recipient is configured.

### 1. Attach a dedicated Oracle Block Volume

Create a new Block Volume in the same availability domain as the replacement VM.
Attach it to the replacement instance with Read/Write access. For this VM, choose
Paravirtualized / Recommended when available; OCI connects a paravirtualized
attachment automatically, while iSCSI requires an explicit connection step. See
the official [OCI attachment guide](https://docs.oracle.com/en-us/iaas/Content/Block/Tasks/attach-compute-volume-attachment.htm)
and [connection guide](https://docs.oracle.com/en-us/iaas/Content/Block/Tasks/connectingtoavolume.htm).

After attaching, inspect the device before formatting anything:

    lsblk -o NAME,SIZE,TYPE,FSTYPE,MOUNTPOINTS,MODEL
    sudo blkid
    sudo wipefs -n /dev/<confirmed-new-device>

Do not run mkfs on a guessed device. Verify that the selected device is the new,
empty backup volume and contains no filesystem/data you need. Once verified,
create an XFS filesystem, mount it at /mnt/anerp-backups, and retrieve its UUID
with blkid. Persist the mount by UUID—not a volatile /dev/sdX name. OCI documents
the _netdev,nofail options for Linux volume mounts; a traditional fstab entry has
this form:

    UUID=<confirmed-volume-uuid> /mnt/anerp-backups xfs defaults,_netdev,nofail 0 2

Then run sudo mount -a and verify:

    findmnt -T /mnt/anerp-backups
    df -hT /mnt/anerp-backups

See [OCI's fstab guidance](https://docs.oracle.com/en-us/iaas/Content/Block/References/fstaboptions.htm).
The backup preflight refuses to accept a directory that resolves to the root
filesystem. The backup volume is used only for encrypted packages, not as the
live PostgreSQL data directory.

### 2. Generate the age recovery identity off the VM

On a trusted administration workstation, generate an age identity and retain the
private file in an offline or separately protected recovery vault:

    age-keygen -o "$HOME/anerp-backup-identity.txt"

The command prints a public recipient line beginning with age1. Copy only the
public recipient to the Oracle VM. Never copy the private identity file to the VM,
GitHub Secrets, this repository, or the backup volume.

On the VM create /etc/anerp/backup.env with root-only permissions and these
plain KEY=value settings:

    ANERP_BACKUP_DESTINATION=/mnt/anerp-backups
    ANERP_BACKUP_AGE_RECIPIENT=age1<your-public-recipient>
    ANERP_BACKUP_KEEP_DAYS=30
    ANERP_BACKUP_ARCHIVE_CONTAINER_PATH=/var/anerp-account-archives

Install the age command on Rocky Linux and protect the file:

    sudo install -d -o root -g root -m 0700 /etc/anerp
    sudo chown root:root /etc/anerp/backup.env
    sudo chmod 0600 /etc/anerp/backup.env

The off-host preflight checks the mounted filesystem, recipient validity,
configuration-file permissions, live app/database/Redis health and Compose
configuration. It does not print the recipient, read a private key, or enable a
timer. It refuses to proceed while the app services are still stopped.

### 3. Preflight and enable the encrypted backup

Open the [Oracle off-host backup workflow](https://github.com/cndrihX/ANERP/actions/workflows/oracle-offhost-backup-setup.yml).
Run it first with Install and run = false to perform the remote preflight. Only
after that passes, run again with Install and run = true to install the systemd
service/timer and create the first encrypted backup. The initial package must
pass its SHA-256 verification before the workflow reports success.

The timer is set to 15:00 UTC (01:00 Papua New Guinea time), after the application's
00:00 PNG database backup schedule. The timer and service use /opt/anerp/current,
so release symlink changes do not leave the unit pointing at an obsolete release
directory.

### 4. Perform an isolated recovery verification

On a trusted recovery workstation or a separate disposable Linux VM, use
deploy/restore-appliance-backup.sh against the encrypted package and the offline
age private identity. The verifier checks the package checksum, decrypts into a
private temporary directory, verifies each component, and restores PostgreSQL
inside a disposable container with --network none. It never overwrites the live
replacement VM database. Preserve the verification report and record the backup
timestamp, checksum, restore duration and validation result.

A passing archive checksum alone is not a recovery test. Do not cut over or
terminate the old VM until the encrypted off-host package has passed isolated
restore verification and business-data checks.


## Verified staging runtime state — 15 December 2026

The guarded preparation workflow completed successfully on source commit
`7de549f5db1c93d45be26a3b2371772a1a8f675d` (GitHub Actions run
`49452718556`, release `7de549f5db1c`).

Verified results:

- PostgreSQL 17 is healthy and authenticated; Redis is healthy.
- SELinux remains Enforcing and persistent container mounts are labelled.
- The initial PostgreSQL dump was written to
  `/opt/anerp/backups/postgres/anerp-postgres-20261215T031325Z.dump`;
  its SHA-256 sidecar matched and an isolated restore smoke test passed.
- The daily local PostgreSQL backup timer is enabled.
- `anerp-app` and `anerp-web` images were built successfully.
- The protected root environment is `root:root` mode `0600`; the staging
  issuer settings were verified in the effective Compose app environment.
- The Vercel Preview automation-bypass credential was transferred securely by
  sync run `49455640693`; the run reported `CONFIGURED`, backed up the
  pre-change environment file and verified the Compose issuer settings.
- The matching ANERP-WEB Preview deployment is `READY` on
  `feat/sandbox-session-lifecycle`, commit
  `202a2db6c921e1dce86932b4a9fa89e0349412ba`; Preview SSO remains enabled.
- Oracle-origin protected HTTPS check run `49457744272` passed. Both
  `/demo/signin` and `/api/licensing/terms` returned HTTP 200 with normal TLS
  certificate validation. The terms API returned all three required documents:
  EULA `2026-12-15`, Service Terms `2026-12-15`, Privacy Policy `2026-12-09`.
- Immutable OVA release `ee6956e15b3d` (commit
  `ee6956e15b3d5b12cbd5d745a88d9cda0f0eba01`) was transferred, checksum
  verified and installed at `/opt/anerp/releases/ee6956e15b3d` by run
  `49457804171`. Archive SHA-256:
  `47f01831b80085ac4936e6ce9bf107ada20a2c11064158204573f46a59c4af80`.
  The current release pointer was not changed (`ACTIVATION=NOT_CHANGED`).

The initial dump is only 826 bytes because the staging database has not yet
received ANERP migrations or customer data. The backup remains on the VM boot
volume; this is not off-host disaster recovery.

**Application state is intentionally stopped.** No ANERP app/worker/scheduler/web
service was started, no migration was run, no subscription was activated, no
legal acceptance was recorded, and no public ingress or TLS was opened.

### Remaining first-boot gates

1. The active `ANERP QA Test Company` now has an active Preview-only
   quarterly licence issued through the normal Platform Super Admin workflow.
   Its licence ID and current term are recorded in the Preview licence test
   section below. It remains unactivated and unbound to an OVA installation.
   Do not issue a second licence or alter the term as part of first boot.
2. Have the authorised company representative/installer accept the current
   EULA, Service Terms and Privacy Policy in the activation flow. Each document
   uses its own published version (EULA and Service Terms `2026-12-15`;
   Privacy Policy `2026-12-09`).
3. Only after the key and legal acceptance are in place, activate the installed
   immutable release, run the approved production migrations, start app/web
   services and perform health, login, tenant-isolation and backup/restore
   smoke tests. Keep the previous release available for rollback.
4. Configure an independent mounted/off-host encrypted backup destination and
   verify recovery before treating the VM as a reliable production candidate.

A real ESXi import/boot, off-host encrypted backup recovery, OCI ingress/TLS,
customer UAT and production cutover remain separate acceptance gates.


## Secure Preview issuer credential handoff and API connectivity — completed

Repository secret `ANERP_LICENSE_PROTECTION_BYPASS_SECRET` was securely
transferred to Oracle. Sync runs `49455640693` and `49457804288` passed;
they verified `CONFIGURED`, the Compose staging issuer and root-owned
`/opt/anerp/.env` mode `0600`, and created a pre-change environment backup.

Oracle-origin check `49457744272` passed both protected HTTPS requests:
`/demo/signin` and `/api/licensing/terms` returned HTTP 200 with TLS
certificate validation enabled. All three required terms documents were
returned with their individual published versions. Preview SSO remains enabled.

Release delivery run `49457804171` installed immutable OVA release
`ee6956e15b3d` under `/opt/anerp/releases/ee6956e15b3d` after all exact-commit
CI, security and container checks passed. Its archive checksum was verified;
the current pointer was not changed and application services were not started.

**Remaining first-boot boundaries:** the staging QA licence still needs to be
issued by an authenticated Platform Super Admin, and the authorised installer
must accept the current legal documents during activation. Migrations and app
startup remain stopped until those steps are completed. Off-host encrypted
backup recovery and a real ESXi import/boot remain separate acceptance tests.

## Preview OVA licence pre-activation checks — 15 December 2026

The Preview issuer and OVA staging profile were tested from the Oracle VM by
GitHub Actions run [49471454240](https://github.com/cndrihX/ANERP/actions/runs/49471454240)
using the dedicated workflow
[`oracle-preview-license-preactivation-check.yml`](.github/workflows/oracle-preview-license-preactivation-check.yml).
The workflow verified the exact Preview issuer URL and staging key identifier
in the protected root environment, validated the effective Compose configuration,
and confirmed the packaged OVA staging public-key source is readable.

The live issuer checks passed:

- The Preview licensing terms endpoint returned HTTP 200 with all three required
  documents: EULA, Service Terms and Privacy Policy (terms version `2026-12-15`).
- A malformed activation request was rejected with HTTP 400 and returned no
  entitlement token or activation secret.
- Validation using fabricated installation credentials for the QA licence was
  rejected with HTTP 403 and status `locked`; no entitlement was issued.

The isolated Preview database currently records:

- Company: `ANERP QA Test Company` (active).
- Licence: `427d5c32-0c7f-424c-a1f1-4b59918e074f`, plan
  `ova_quarterly`, status `active`.
- Issued/start time: `2026-12-15T04:13:07Z`.
- Recorded expiry: `2028-03-15T04:13:07Z`.
- `activated_at`, `installation_id` and `last_validated_at` are still null;
  there are zero activation rows and zero legal-terms acceptance rows.

**Term review required:** the plan code represents a three-month quarterly plan,
while the recorded expiry is fifteen months after issue. This may reflect a
prior annual term plus a later quarterly extension; it has not been changed by
the smoke test. Confirm the intended cumulative term through the licensing
history before using it as a definitive expiry expectation.

This was a pre-activation and fail-closed test only. The workflow did not accept
legal terms, activate or bind the licence, issue an entitlement token, write to
the Preview licence tables, start or restart OVA services, or run migrations.
The result is **pre-activation checks passed**, not end-to-end OVA activation.

### Remaining activation gates

1. The authorised QA company representative/installer must review and accept
   the currently published EULA, Service Terms and Privacy Policy in the OVA
   activation flow. The assistant must not create this acceptance on the
   representative's behalf.
2. After that acceptance is recorded, activate the installed OVA through its
   real first-boot flow using the Preview issuer and staging public key. Then
   test the returned RS256 entitlement locally and online validation against
   the same installation/fingerprint.
3. Test rejection of a wrong key ID, wrong installation ID/fingerprint, expired
   subscription and revoked/suspended licence. Exercise offline grace and
   reconnect validation only after successful activation.
4. Keep production credentials and the production issuer entirely separate.
   Do not treat these Preview checks as production readiness or customer UAT.


## Signed commercial blueprint central registration — 15 December 2026

The commercial blueprint installation path now shares the central licensing
authority used by ordinary OVA key activation:

- OVA first boot verifies the matching signed licence artefact and blueprint
  manifest, stages a retry-safe installation identity, and submits their exact
  signatures to the Preview/production issuer selected by the installation
  environment.
- The issuer accepts a claim only when both artefacts match a paid commercial
  proposal and the company, subscription, plan, start date and expiry are valid.
  The issuer binds one installation ID, hardware fingerprint and activation
  secret; a different installation cannot claim the same licence.
- The first-boot wizard retrieves the currently published EULA, Service Terms
  and Privacy Policy, requires the installer to identify the authorised
  representative and record acceptance of each current document version, and
  fails closed when the required documents are unavailable.
- Commercial-artifact installations use the same central validation route as
  key-activated installations. A central 402/403/404 response locks the OVA;
  temporary connectivity failures may use only the configured offline grace.
  The signed artefacts remain immutable proof of the paid setup, not a bypass
  around subsequent suspension, revocation or expiry.
- The local encrypted pending registration preserves its installation identity
  for safe first-boot retries if the issuer response is interrupted or the local
  company transaction must be retried.

Automated evidence on 15 December 2026:

- OVA CI on commit
  `9a3b006bfbe9fc739568a5abb332fa229cb7451a`: 363 passed, 2 skipped,
  2,944 assertions; PostgreSQL RLS integration as NOBYPASSRLS: 20 passed,
  60 assertions; container build passed.
- The subsequent OVA workflow commit `d9dbe31bcf103daa2f3fda1f87f5590e49f457b7`
  also passed CI, container build and security checks.
- Security checks passed secret scanning, container vulnerability scanning
  and PHP dependency audit.
- Rocky Linux Playwright run
  [49476361313](https://github.com/cndrihX/ANERP/actions/runs/49476361313)
  passed 13 protected-Preview login-rendering and anonymous-access checks against
  WEB commit `bd1d2b443581ed008a0b78c124ed8fc58304ab43`.

**Not yet an executed live import:** the Preview database has no paid commercial
proposal or signed deliverables, the OVA HTTPS API has not been published and
started, and the first-boot representative acceptance has not occurred. The
automated tests exercise the registration and revoke-lock logic with synthetic
fixtures; they do not claim an actual paid receipt, production blueprint import,
or customer OVA activation. The OVA immutable source release
`9a3b006bfbe9` was transferred and checksum-verified on Oracle, but it was not
activated and no application services or migrations were started.

Before the first live commercial import, provision the isolated OVA API behind
validated HTTPS, configure the Preview `ANERP_API_BASE_URL`, create a paid
test proposal through an authorised test payment path, accept the current
documents through the first-boot wizard as the authorised representative, and
verify the imported company, initial owner and post-import licence checks. Keep
the production issuer, payment credentials and production database separate.
