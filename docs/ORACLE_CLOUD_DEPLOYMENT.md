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
