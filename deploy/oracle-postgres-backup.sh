#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

ROOT="/opt/anerp"
RELEASE="$ROOT/current"
BACKUP_DIR="$ROOT/backups/postgres"
LOCK_FILE="/run/lock/anerp-postgres-backup.lock"

[[ -L "$RELEASE" && -f "$RELEASE/docker-compose.yml" && -f "$RELEASE/docker-compose.oracle.yml" ]] || {
  echo "ANERP current release is not prepared." >&2
  exit 2
}
[[ -r "$ROOT/.env" ]] || { echo "ANERP environment file is missing." >&2; exit 2; }

install -d -o root -g root -m 0700 "$BACKUP_DIR" /run/lock
exec 9>"$LOCK_FILE"
flock -n 9 || { echo "Another PostgreSQL backup is running." >&2; exit 3; }

COMPOSE=(
  docker compose
  --project-name anerp
  --project-directory "$RELEASE"
  --env-file "$ROOT/.env"
  --file "$RELEASE/docker-compose.yml"
  --file "$RELEASE/docker-compose.oracle.yml"
)

STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
FINAL="$BACKUP_DIR/anerp-postgres-$STAMP.dump"
TMP="$(mktemp "$BACKUP_DIR/.anerp-postgres.XXXXXX")"
LISTING="$(mktemp "$BACKUP_DIR/.anerp-postgres-list.XXXXXX")"
cleanup() {
  rm -f -- "$TMP" "$LISTING"
}
trap cleanup EXIT

"${COMPOSE[@]}" exec -T db sh -lc 'pg_dump --no-password --format=custom --compress=6 --no-owner --no-acl --username="$POSTGRES_USER" --dbname="$POSTGRES_DB"' > "$TMP"
[[ -s "$TMP" && "$(stat -c %s "$TMP")" -ge 64 ]] || {
  echo "PostgreSQL dump is empty or too small." >&2
  exit 4
}
"${COMPOSE[@]}" exec -T db sh -lc 'pg_restore --list' < "$TMP" > "$LISTING"
[[ -s "$LISTING" ]] || { echo "pg_restore could not enumerate the backup." >&2; exit 4; }

chmod 0600 "$TMP"
mv "$TMP" "$FINAL"
sha256sum "$FINAL" > "$FINAL.sha256"
chmod 0600 "$FINAL" "$FINAL.sha256"
rm -f "$LISTING"

while IFS= read -r -d '' old_file; do
  rm -f -- "$old_file" "$old_file.sha256"
done < <(find "$BACKUP_DIR" -maxdepth 1 -type f -name 'anerp-postgres-*.dump' -mtime +30 -print0)

echo "POSTGRES_BACKUP=VERIFIED"
echo "BACKUP_FILE=$FINAL"
echo "BACKUP_SIZE_BYTES=$(stat -c %s "$FINAL")"
echo "CHECKSUM_FILE=$FINAL.sha256"
echo "RETENTION_DAYS=30"
echo "BACKUP_LOCATION=LOCAL_BOOT_VOLUME_ONLY"
