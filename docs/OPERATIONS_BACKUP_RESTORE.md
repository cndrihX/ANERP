# ANERP OVA backup, restore and maintenance runbook

## Purpose and ownership

This runbook covers the current Docker Compose OVA implementation. Assign a named system owner and backup custodian before production. Agree retention, access controls and recovery objectives with the business owner. Store backup encryption keys outside the backup destination.

## Data to protect

The PostgreSQL database is the authoritative store for company, finance, inventory, procurement, sales/POS, HR, payroll, company settings, audit and approval records. Also plan off-host protection for:
- user-uploaded documents and generated attachments stored in persistent application storage;
- encrypted user offboarding archives;
- deployment configuration and secret inventory (never include a plaintext .env in ordinary backups);
- release version, container image tags and migration version;
- operational logs needed for incident investigation.

The scheduled PostgreSQL dump does not prove that every uploaded file, host configuration file, external archive mount or deployment secret has been backed up. Include those items in the organisation's off-host backup plan where needed.

## Built-in midnight schedule

A dedicated Compose scheduler container runs php artisan schedule:work. Schedule timezone is Pacific/Port_Moresby (PNG local time).

| PNG time | Scheduled command | Behavior |
|---|---|---|
| 00:00 | anerp:database-backup --reason="midnight scheduled backup" | Creates a PostgreSQL custom-format full dump and verifies it. |
| 00:20 | anerp:database-maintenance | Refuses to run without a verified dump created on the current PNG business date; then runs VACUUM ANALYZE and prunes expired dumps according to the company retention setting. |

The actual Laravel command signatures are **anerp:database-backup** and **anerp:database-maintenance**. To inspect the registered schedule and runtime state:

    docker compose ps scheduler
    docker compose logs --since=24h scheduler
    docker compose exec -T scheduler php artisan schedule:list

The schedule page in Company Admin displays Laravel's registered timetable and a freshness indicator for a shared-volume heartbeat written every minute by the scheduler process. A fresh heartbeat is evidence that the scheduler loop is running; it does not prove that a particular backup or maintenance job succeeded. Confirm container status and scheduler logs after installation and during operational checks.

## Backup from Company Admin

Open Company Administration → System & appliance settings → Database protection & maintenance. A role needs the System Settings Read permission plus **system.backup.run**.

**Backup database now** creates a PostgreSQL custom-format dump under persistent OVA storage:

    storage/app/private/backups

The service verifies the dump using pg_restore --list. Only readable, structurally valid dumps are listed as restorable. Record the file name, size, timestamp and operator. Copy required backups to a separate off-appliance encrypted destination.

The retention setting is company-configurable from 1 to 365 days (default 30). Expired verified dumps are pruned by the 00:20 maintenance command only after today's verified backup is present.

## Manual backup from the Ubuntu guest

Use this only for an approved maintenance procedure. Do not put database passwords in shell history.

    umask 077
    STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
    docker compose exec -T db sh -lc 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' > "anerp-$STAMP.dump"
    test -s "anerp-$STAMP.dump"
    pg_restore --list "anerp-$STAMP.dump" >/dev/null

Encrypt before transferring to off-host storage using an approved method and a key held outside the server. For example, with age:

    age -r "$BACKUP_AGE_RECIPIENT" -o "anerp-$STAMP.dump.age" "anerp-$STAMP.dump"
    shred -u "anerp-$STAMP.dump"

Protect the matching private identity offline. Never store it beside the encrypted backup.

## Restore from Company Admin

Restore is destructive and requires **system.database.restore** plus the System Settings Read permission.

1. Select a verified backup from the list.
2. Confirm a maintenance window and sign out active users where practical.
3. Type the exact confirmation string **RESTORE <company name>**.
4. Submit Restore database.
5. ANERP first creates a separate pre-restore safety backup.
6. PostgreSQL restores the selected custom-format dump using a single transaction and exits on error.
7. If the restore fails, PostgreSQL rolls back the restore transaction and retains the safety backup. The error is shown to the administrator and written to operational logs.
8. Verify login, company membership, representative inventory, finance and payroll data, audit/approval records and relevant attachments before reopening normal operations.

Restore should only be run against the intended OVA database. For a recovery drill, use an isolated database/OVA and never overwrite production.

## Restore drill in an isolated environment

1. Select a backup and verify its provenance and checksum.
2. Decrypt it into a restricted temporary directory.
3. Restore into a new isolated PostgreSQL instance, never over the live database.
4. Inspect the archive with pg_restore --list.
5. Start the matching ANERP release against the restored database.
6. Apply migrations only where the release procedure requires them; do not blindly migrate an evidence copy.
7. Verify sign-in, company/branch separation, representative inventory, payroll, finance records, report totals, audit events and required uploaded files.
8. Record elapsed recovery time, missing-data window, errors, validation evidence and approver sign-off.
9. Remove temporary plaintext copies securely after the drill.

Example for a disposable database:

    pg_restore --clean --if-exists --no-owner --role="$RESTORE_DB_USER" \
      --dbname="$RESTORE_DATABASE_URL" "anerp-restore.dump"

## Database repair and cache maintenance

The Company Admin **Repair / reindex database** action requires **system.database.repair**, the System Settings Read permission and a typed **REPAIR <company name>** confirmation. It creates a safety backup, runs REINDEX DATABASE and then VACUUM ANALYZE. Reindexing can lock database objects and should be run during an approved maintenance window. This function is routine PostgreSQL maintenance; it is not forensic repair of damaged database files or a replacement for restore.

**Clear application cache** requires **system.cache.clear** and runs Laravel optimize:clear. It does not delete business records, database backups or user offboarding archives. Expect the application to rebuild caches after the operation.

## Network and system diagnostics

The Company Admin ping/DNS function requires **system.network.diagnostics**. It resolves a host from the OVA app container using getent ahosts and sends three ICMP echo requests. ICMP may be blocked independently of application connectivity.

The system-log view requires **system.logs.view** and reads only application .log files from storage/logs, with a bounded tail. The schedule page requires **system.scheduler.view** and reports the registered Laravel schedule. Neither page substitutes for host-level monitoring.

## User offboarding archives

Before a login is deleted, the member's company role must be resigned and the membership made inactive. The archive service gathers company-scoped records associated with the user and linked HR employee IDs, compresses them, encrypts them using the OVA application key and calculates SHA-256. The HR employee master and payroll history remain in the company database; the login link is removed.

System settings allow an internal private archive directory or a mounted external destination. The external directory is configured through ANERP_ARCHIVE_HOST_PATH and must be writable by container UID 33 (www-data). A missing or unwritable destination stops account deletion.

The account archive deliberately rejects excessively large collections (per-table and aggregate row limits, and a 256 MiB encrypted archive limit). For an oversized user, take a verified full database backup and use an assisted offboarding procedure; do not bypass the limits or claim the user archive is complete. Accounts with memberships in other companies must be offboarded by each company before the global login can be removed.

After a successful offboarding, open Company access → **Account archives** to review the archive register. Each row records the former employee, destination, creation time, filename and SHA-256 checksum. Download serves only the encrypted `.json.gz.enc` file. The OVA rechecks the file checksum against the database manifest before it is sent; a mismatch blocks the download. Transfer the encrypted file to the approved off-host retention location and verify the checksum there. The browser does not decrypt or restore user archives.

Keep the OVA `APP_KEY` recovery material in the organisation's protected key escrow. The archive uses the application key for authenticated encryption. Replacing `APP_KEY` without preserving the prior key and a tested recovery procedure makes existing archives unreadable. The OVA provides a protected encrypted-file export and integrity check; a self-service archive decrypt/import/restore wizard is not implemented, so evidentiary recovery must use a controlled assisted procedure and the correct retained key.

## Suggested off-host policy and recovery objectives

Agree a business retention policy that covers daily, weekly and monthly restore points. Keep at least one independent off-host copy; a same-datastore ESXi snapshot is not an independent backup. Alert on missed backups, failed verification, failed encryption, insufficient free space and stale restore points. Consider PostgreSQL WAL/PITR archiving only after configuring and testing it.

The business owner must approve a realistic Recovery Point Objective (RPO) and Recovery Time Objective (RTO). ANERP has no guaranteed RPO/RTO until backup frequency, off-host copies, restore duration and business validation have been measured.

## Evidence log

For each backup or restore record the timestamp, operator, source release, backup identifier, destination, checksum, encryption verification, restore target, elapsed time, validation results, exceptions and approver.

## Safety

- Never test restore against the production database.
- Never email database dumps or upload plaintext dumps to public storage.
- Never commit .env, passwords, private keys, database URLs or customer data.
- ESXi snapshots are not a substitute for application-consistent database backups.
- A successful container or Vercel build is not evidence of a witnessed ESXi restore or network rollback drill.


## Host and Docker log snapshots

The OVA Company Admin log viewer can show both Laravel application logs and bounded host/Docker snapshots. The application container receives the snapshot directory as a **read-only bind mount**; it is not given the Docker socket or host root access.

From the OVA guest on the host, run the following once from the ANERP checkout:

```bash
sudo bash deploy/host-log-snapshot.sh
```

The script records the current Compose service status, recent Compose logs for app/web/database/Redis/worker/scheduler, and Docker/containerd journal entries. Snapshots are bounded (default 500 lines and the last 24 hours), scrub common credential key/value patterns, and are made readable only to root and the OVA web-server group (GID 33). This is a defensive scrub, not a guarantee that arbitrary log text contains no confidential or personal data. Keep access to the Company Admin System Logs permission restricted.

For automatic refresh, install the supplied systemd unit and timer after changing `/opt/anerp` to the actual ANERP checkout directory, then run:

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now anerp-host-log-snapshot.timer
sudo systemctl list-timers anerp-host-log-snapshot.timer
```

The Compose bind mount defaults to `./data/host-logs`. To use another host directory, set `ANERP_HOST_LOG_SNAPSHOT_PATH` in the deployment environment and use the same value when running the host snapshot script. The dashboard shows the snapshot modification time; absence or staleness means the host timer has not produced a current snapshot. Host snapshots supplement, but do not replace, full incident-response collection from the Ubuntu host.


## Encrypted whole-appliance backup to an off-appliance destination

The Company Admin 00:00 job creates and verifies the PostgreSQL database dump. That database-only dump is not a complete appliance recovery package. The host-side `deploy/backup-appliance.sh` routine adds the persistent application storage volume (uploaded files, staged approval evidence and internal user archives), the external user-archive mount, Redis persistence files, a source-code snapshot, the deployment `.env`, Compose definition and release commit reference. It creates an encrypted `.tar.gz.age` package and an adjacent SHA-256 manifest.

The external destination must be a separately mounted filesystem (for example a protected NFS/SMB backup share or an encrypted removable backup volume). The routine refuses to write to the application checkout or the root filesystem. The complete package is encrypted using an age public recipient; keep the matching private identity in a separate organisational vault. Do not put the private identity on the OVA.

### Configure and run

1. Generate an age key pair on a secure administration workstation. Retain the private identity in the organisation's offline recovery vault. Copy only the public recipient string to the OVA. Install the `age` package on the OVA host.
2. Mount the external backup destination at `/mnt/anerp-backups` using the approved host mount configuration. Confirm the mount is present before enabling the timer.
Before enabling the timer, set the Ubuntu guest timezone to PNG local time and verify it:

    sudo timedatectl set-timezone Pacific/Port_Moresby
    timedatectl status

3. Create `/etc/anerp/backup.env` with root-only permissions:

    ANERP_BACKUP_DESTINATION=/mnt/anerp-backups
    ANERP_BACKUP_AGE_RECIPIENT=age1...
    ANERP_BACKUP_KEEP_DAYS=30
    ANERP_BACKUP_ARCHIVE_CONTAINER_PATH=/var/anerp-account-archives

4. Install the service and timer. The default unit expects the ANERP checkout at `/opt/anerp`; adjust `WorkingDirectory` and `ExecStart` if your approved installation path differs.

    sudo install -d -o root -g root -m 0700 /etc/anerp
    sudo chmod 0600 /etc/anerp/backup.env
    sudo install -m 0644 deploy/systemd/anerp-appliance-backup.service /etc/systemd/system/
    sudo install -m 0644 deploy/systemd/anerp-appliance-backup.timer /etc/systemd/system/
    sudo systemctl daemon-reload
    sudo systemctl enable --now anerp-appliance-backup.timer
    systemd-analyze calendar '*-*-* 01:00:00'

5. Run one supervised test and inspect the result:

    sudo systemctl start anerp-appliance-backup.service
    sudo systemctl status anerp-appliance-backup.service
    sudo journalctl -u anerp-appliance-backup.service --since today
    sha256sum -c /mnt/anerp-backups/anerp-appliance-<host>-<UTC-timestamp>.tar.gz.age.sha256

The default timer runs daily at 01:00 PNG time, after the database-only 00:00 backup and 00:20 maintenance. It keeps encrypted appliance packages for the configured 1–365 days. It uses `age` encryption and does not upload to an unconfigured cloud provider; the mounted destination must itself be an approved off-appliance target.

### Recovery contents and limitations

The encrypted package contains a PostgreSQL custom-format dump, persistent application storage, the configured external account-archive directory, Redis persistence data, a source-code snapshot, the deployment environment file and release/configuration material. Restore the database into a new isolated PostgreSQL instance first; restore the storage and archive packages into a matching ANERP release and preserve the original APP_KEY before opening the application. Restore Redis only where the recovery plan requires its queue state; cache entries can otherwise be rebuilt. Do not extract a production backup over a running production storage volume.

This host backup is an operational package, not a guarantee of a transactionally atomic snapshot across PostgreSQL, Redis and uploaded files while users are writing. For strict consistency, run it during an approved maintenance window with business writes quiesced, then restart services and verify health. A completed archive and checksum do not prove a successful recovery: perform a witnessed restore into a disposable OVA, verify database/storage/attachment linkage and sign the recovery evidence pack. The CI smoke test uses mock Docker and a mock age command to test package and manifest flow; it does not prove real encryption, remote mount availability, off-site transfer or a restore.


### Isolated encrypted package recovery verification

After a host backup has been created, use `deploy/restore-appliance-backup.sh` from an authorised operator workstation or the OVA host. It requires the encrypted package, the separately protected age identity file, an empty evidence directory outside the ANERP checkout, and the exact confirmation:

    VERIFY ANERP BACKUP IN ISOLATED POSTGRESQL

Example:

    ANERP_RESTORE_BACKUP=/mnt/anerp-backups/anerp-appliance-host-20261211T010000Z.tar.gz.age \
    ANERP_BACKUP_AGE_IDENTITY_FILE=/secure/recovery/anerp-age-identity.txt \
    ANERP_RESTORE_EVIDENCE_DIR=/var/tmp/anerp-restore-evidence \
    ANERP_RESTORE_CONFIRMATION="VERIFY ANERP BACKUP IN ISOLATED POSTGRESQL" \
      sudo -E bash deploy/restore-appliance-backup.sh

The verifier checks the outer SHA-256, decrypts the package into a private temporary directory, checks every package component and internal checksum, then starts a `postgres:17-alpine` container with `--network none`. It restores the database into that throwaway database and confirms the migrations table and schema are readable. It also verifies the application storage, external account-archive, Redis and source tar archives. The verifier removes the temporary container and decrypted working directory on exit and writes only a non-secret verification report.

This is a database restore drill and archive-integrity test, not a full OVA rebuild: it never changes the running ANERP PostgreSQL service, Docker Compose volumes, live storage, Redis, VM or ESXi inventory. A witnessed OVA restore/boot and business data verification remain required before release.
