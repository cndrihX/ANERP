#!/usr/bin/env bash
set -Eeuo pipefail

# Verify an encrypted appliance package and exercise PostgreSQL recovery only
# inside a disposable container isolated from all networks and live ERP DBs.
: "${ANERP_RESTORE_BACKUP:?Set ANERP_RESTORE_BACKUP to the encrypted .tar.gz.age file}"
: "${ANERP_BACKUP_AGE_IDENTITY_FILE:?Set ANERP_BACKUP_AGE_IDENTITY_FILE to the age private identity file}"
: "${ANERP_RESTORE_CONFIRMATION:?Type the exact isolated restore confirmation}"
: "${ANERP_RESTORE_EVIDENCE_DIR:?Set ANERP_RESTORE_EVIDENCE_DIR to a new evidence directory outside the ANERP checkout}"

EXPECTED="VERIFY ANERP BACKUP IN ISOLATED POSTGRESQL"
[[ "$ANERP_RESTORE_CONFIRMATION" == "$EXPECTED" ]] || { echo "Confirmation mismatch. Type exactly: $EXPECTED" >&2; exit 2; }

for command in age sha256sum tar docker realpath mktemp openssl; do
  command -v "$command" >/dev/null 2>&1 || { echo "Required command is missing: $command" >&2; exit 1; }
done

BACKUP="$(realpath "$ANERP_RESTORE_BACKUP")"
IDENTITY="$(realpath "$ANERP_BACKUP_AGE_IDENTITY_FILE")"
[[ -f "$BACKUP" && -s "$BACKUP" && "$BACKUP" == *.tar.gz.age ]] || { echo "Encrypted backup is missing or invalid." >&2; exit 3; }
[[ -f "$IDENTITY" && -s "$IDENTITY" && ! -L "$ANERP_BACKUP_AGE_IDENTITY_FILE" ]] || { echo "Age identity file is missing or unsafe." >&2; exit 3; }
[[ -f "$BACKUP.sha256" && ! -L "$BACKUP.sha256" ]] || { echo "Adjacent SHA-256 manifest is missing." >&2; exit 3; }
EVIDENCE="$(mkdir -p "$ANERP_RESTORE_EVIDENCE_DIR" && realpath "$ANERP_RESTORE_EVIDENCE_DIR")"
PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
case "$EVIDENCE" in "$PROJECT_DIR"|"$PROJECT_DIR"/*) echo "Evidence directory must be outside the live ANERP checkout." >&2; exit 3;; esac
[[ -z "$(find "$EVIDENCE" -mindepth 1 -maxdepth 1 -print -quit)" ]] || { echo "Evidence directory must be empty before the run." >&2; exit 3; }

WORK_DIR="$(mktemp -d "${TMPDIR:-/var/tmp}/anerp-restore-check.XXXXXX")"
chmod 0700 "$WORK_DIR"
CONTAINER="anerp-restore-check-$(date +%s)-$(printf '%04x' "$RANDOM")"
DB_PASSWORD="$(openssl rand -hex 32)"
cleanup() {
  local status="$?"
  docker rm -f "$CONTAINER" >/dev/null 2>&1 || true
  rm -rf -- "$WORK_DIR"
  exit "$status"
}
trap cleanup EXIT INT TERM

echo "Verifying encrypted backup checksum..."
(cd "$(dirname "$BACKUP")" && sha256sum --check "$(basename "$BACKUP").sha256")

echo "Decrypting backup into a private temporary directory..."
age -d -i "$IDENTITY" -o "$WORK_DIR/appliance.tar.gz" "$BACKUP"
tar -tzf "$WORK_DIR/appliance.tar.gz" >/dev/null
tar -xzf "$WORK_DIR/appliance.tar.gz" -C "$WORK_DIR"
cd "$WORK_DIR"
[[ -s postgres.dump && -s storage.tar.gz && -s account-archives.tar.gz && -s redis-data.tar.gz && -s source-code.tar.gz && -s deployment.env && -s docker-compose.yml && -s docker-compose.oracle.yml && -s SHA256SUMS ]] || {
  echo "The package is missing one or more required appliance backup components." >&2
  exit 4
}
sha256sum --check SHA256SUMS
tar -tzf storage.tar.gz >/dev/null
tar -tzf account-archives.tar.gz >/dev/null
tar -tzf redis-data.tar.gz >/dev/null
tar -tzf source-code.tar.gz >/dev/null

echo "Starting isolated PostgreSQL 17 restore verifier..."
docker run --detach --network none --name "$CONTAINER" \
  --env POSTGRES_PASSWORD="$DB_PASSWORD" \
  --env POSTGRES_DB=postgres \
  postgres:17-alpine >/dev/null
READY=0
for attempt in $(seq 1 60); do
  if docker exec --env PGPASSWORD="$DB_PASSWORD" "$CONTAINER" pg_isready --username=postgres --dbname=postgres >/dev/null 2>&1; then
    READY=1
    break
  fi
  sleep 2
done
[[ "$READY" == "1" ]] || { echo "Disposable PostgreSQL did not become ready." >&2; exit 5; }

docker cp "$WORK_DIR/postgres.dump" "$CONTAINER:/tmp/anerp-restore.dump" >/dev/null
docker exec --env PGPASSWORD="$DB_PASSWORD" "$CONTAINER" pg_restore --list /tmp/anerp-restore.dump >/dev/null
docker exec --env PGPASSWORD="$DB_PASSWORD" "$CONTAINER" createdb --username=postgres anerp_restore_check
docker exec --env PGPASSWORD="$DB_PASSWORD" "$CONTAINER" pg_restore \
  --username=postgres --dbname=anerp_restore_check --no-owner --no-acl \
  --single-transaction --exit-on-error /tmp/anerp-restore.dump

MIGRATION_COUNT="$(docker exec --env PGPASSWORD="$DB_PASSWORD" "$CONTAINER" psql --username=postgres --dbname=anerp_restore_check --no-psqlrc --tuples-only --no-align --command='SELECT COUNT(*) FROM migrations' | tr -d '[:space:]')"
[[ "$MIGRATION_COUNT" =~ ^[0-9]+$ && "$MIGRATION_COUNT" -gt 0 ]] || { echo "Restored database migrations table is missing or empty." >&2; exit 6; }
TABLE_COUNT="$(docker exec --env PGPASSWORD="$DB_PASSWORD" "$CONTAINER" psql --username=postgres --dbname=anerp_restore_check --no-psqlrc --tuples-only --no-align --command="SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='public' AND table_type='BASE TABLE'" | tr -d '[:space:]')"

{
  echo "ANERP isolated appliance backup verification"
  echo "verified_at_utc=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  echo "backup_file=$(basename "$BACKUP")"
  echo "backup_sha256=$(sha256sum "$BACKUP" | awk '{print $1}')"
  echo "postgres_restore=passed"
  echo "migrations_count=$MIGRATION_COUNT"
  echo "public_table_count=$TABLE_COUNT"
  echo "storage_archive=readable"
  echo "account_archive_bundle=readable"
  echo "redis_archive=readable"
  echo "source_snapshot=readable"
  echo "live_erp_database=not_touched"
  echo "esxi_vm=not_created_or_modified"
} > "$EVIDENCE/verification-report.txt"
chmod 0600 "$EVIDENCE/verification-report.txt"

echo "Isolated backup verification passed."
cat "$EVIDENCE/verification-report.txt"
