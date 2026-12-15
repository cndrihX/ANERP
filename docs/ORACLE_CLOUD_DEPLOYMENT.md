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

The initial dump is only 826 bytes because the staging database has not yet
received ANERP migrations or customer data. The backup remains on the VM boot
volume; this is not off-host disaster recovery.

**Application state is intentionally stopped.** No ANERP app/worker/scheduler/web
service was started, no migration was run, no subscription was activated, no
legal acceptance was recorded, and no public ingress or TLS was opened.

### Remaining first-boot gates

1. Securely provision the Vercel Preview automation-bypass secret to the
   root-owned Oracle environment. The secret is still missing; never commit it
   or expose it in Action logs.
2. Have the Platform Super Admin issue a valid subscription for the existing
   active staging company and deliver the one-time key through a secure channel.
3. Have the authorised company representative/installer accept the current
   EULA, Service Terms and Privacy Policy in the activation flow.
4. Only then run the approved migration/activation sequence, start the
   application containers and perform health, login, tenant-isolation and
   backup/restore smoke tests.

A real ESXi import/boot, off-host encrypted backup recovery, OCI ingress/TLS,
customer UAT and production cutover remain separate acceptance gates.


## Secure Preview issuer credential handoff

The staging profile sync workflow can now provision the Vercel automation
bypass safely. Store a Project Protection Bypass for Automation value in the
GitHub repository Actions secret
`ANERP_LICENSE_PROTECTION_BYPASS_SECRET` (repository:
`cndrihX/ANERP`), then run the Oracle ANERP staging licence profile sync
workflow. The workflow streams the value through the pinned SSH standard-input
channel; on Oracle it validates the format, backs up the existing protected
environment file and atomically writes the secret with its existing
`root:root` mode `0600`. It does not expose the value in Git, remote process
arguments or logs. Preview SSO remains enabled. A successful sync confirms
only credential provisioning, not licence activation or first boot.
