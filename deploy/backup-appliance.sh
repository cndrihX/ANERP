#!/usr/bin/env bash
set -Eeuo pipefail

# Run on the Ubuntu OVA host. The destination must be a separately mounted
# filesystem (NFS/SMB/backup disk); the package is encrypted with an age recipient.
: "${ANERP_BACKUP_DESTINATION:?Set ANERP_BACKUP_DESTINATION to a mounted off-appliance backup directory}"
: "${ANERP_BACKUP_AGE_RECIPIENT:?Set ANERP_BACKUP_AGE_RECIPIENT to the age public recipient key}"

for command in docker tar age sha256sum find realpath mktemp flock install; do
  command -v "$command" >/dev/null 2>&1 || { echo "Required command is missing: $command" >&2; exit 1; }
done

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$PROJECT_DIR"
[[ -s "$PROJECT_DIR/.env" ]] || { echo "The OVA .env file is missing or empty." >&2; exit 1; }
[[ -s "$PROJECT_DIR/docker-compose.oracle.yml" ]] || {
  echo "The Oracle Compose overlay is missing; refusing an incomplete recovery package." >&2
  exit 1
}

DESTINATION="$(mkdir -p "$ANERP_BACKUP_DESTINATION" && realpath "$ANERP_BACKUP_DESTINATION")"
[[ -d "$DESTINATION" && ! -L "$ANERP_BACKUP_DESTINATION" && -w "$DESTINATION" ]] || {
  echo "Backup destination is not a safe, writable directory." >&2
  exit 1
}
case "$DESTINATION" in
  "$PROJECT_DIR"|"$PROJECT_DIR"/*)
    echo "Refusing to write an appliance backup inside the application checkout." >&2
    exit 2
    ;;
esac

if [[ "${ANERP_BACKUP_ALLOW_LOCAL:-0}" != "1" ]]; then
  command -v findmnt >/dev/null 2>&1 || { echo "findmnt is required to verify the external backup mount." >&2; exit 1; }
  MOUNT_TARGET="$(findmnt -n -o TARGET --target "$DESTINATION" 2>/dev/null || true)"
  if [[ -z "$MOUNT_TARGET" || "$MOUNT_TARGET" == "/" ]]; then
    echo "The destination is not on a separately mounted filesystem. Mount the off-appliance backup share first." >&2
    exit 2
  fi
fi

KEEP_DAYS="${ANERP_BACKUP_KEEP_DAYS:-30}"
if ! [[ "$KEEP_DAYS" =~ ^[0-9]+$ ]] || (( KEEP_DAYS < 1 || KEEP_DAYS > 365 )); then
  echo "ANERP_BACKUP_KEEP_DAYS must be between 1 and 365." >&2
  exit 2
fi

RUNNING_SERVICES="$(docker compose ps --services --status running)"
for service in app db redis; do
  if ! grep -Fxq "$service" <<<"$RUNNING_SERVICES"; then
    echo "Required Compose service '$service' is not running; refusing an incomplete backup." >&2
    exit 3
  fi
done

exec 9>"$DESTINATION/.anerp-appliance-backup.lock"
flock -n 9 || { echo "Another ANERP appliance backup is already running." >&2; exit 4; }

WORK_DIR="$(mktemp -d "${TMPDIR:-/var/tmp}/anerp-appliance-backup.XXXXXX")"
chmod 0700 "$WORK_DIR"
OUTPUT_TMP=""
cleanup() {
  local status="$?"
  if [[ -n "$OUTPUT_TMP" && -e "$OUTPUT_TMP" ]]; then rm -f -- "$OUTPUT_TMP"; fi
  rm -rf -- "$WORK_DIR"
  exit "$status"
}
trap cleanup EXIT INT TERM

STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
HOST="$(hostname -s 2>/dev/null || hostname)"
SAFE_HOST="$(printf '%s' "$HOST" | tr -cs 'A-Za-z0-9._-' '-')"
BASENAME="anerp-appliance-${SAFE_HOST}-${STAMP}"
OUTPUT_FILE="$DESTINATION/$BASENAME.tar.gz.age"
OUTPUT_TMP="$OUTPUT_FILE.tmp"

echo "Creating PostgreSQL custom-format backup..."
docker compose exec -T db sh -lc 'pg_dump --no-password --format=custom --compress=6 --no-owner --no-acl --username="$POSTGRES_USER" --dbname="$POSTGRES_DB"' > "$WORK_DIR/postgres.dump"
[[ -s "$WORK_DIR/postgres.dump" ]] || { echo "PostgreSQL backup is empty." >&2; exit 5; }
docker compose exec -T db sh -lc 'pg_restore --list' < "$WORK_DIR/postgres.dump" > "$WORK_DIR/postgres-verify.txt" 2>&1

echo "Creating persistent application storage snapshot..."
docker compose exec -T app tar --exclude='app/private/backups/*' --exclude='framework/cache/*' --exclude='framework/sessions/*' --exclude='framework/views/*' --exclude='logs/*' -czf - -C /var/www/html/storage . > "$WORK_DIR/storage.tar.gz"
[[ -s "$WORK_DIR/storage.tar.gz" ]] || { echo "Application storage snapshot is empty." >&2; exit 5; }

ARCHIVE_CONTAINER_PATH="${ANERP_BACKUP_ARCHIVE_CONTAINER_PATH:-/var/anerp-account-archives}"
echo "Creating external user archive snapshot from $ARCHIVE_CONTAINER_PATH..."
docker compose exec -T app tar -czf - -C "$ARCHIVE_CONTAINER_PATH" . > "$WORK_DIR/account-archives.tar.gz"
[[ -s "$WORK_DIR/account-archives.tar.gz" ]] || { echo "External account archive snapshot is empty." >&2; exit 5; }

echo "Saving Redis persistence files..."
docker compose exec -T redis redis-cli SAVE >/dev/null
docker compose exec -T redis tar -czf - -C /data . > "$WORK_DIR/redis-data.tar.gz"
[[ -s "$WORK_DIR/redis-data.tar.gz" ]] || { echo "Redis persistence snapshot is empty." >&2; exit 5; }

install -m 0600 "$PROJECT_DIR/.env" "$WORK_DIR/deployment.env"
install -m 0600 "$PROJECT_DIR/docker-compose.yml" "$WORK_DIR/docker-compose.yml"
install -m 0600 "$PROJECT_DIR/docker-compose.oracle.yml" "$WORK_DIR/docker-compose.oracle.yml"
SOURCE_PATHS=()
for relative in app artisan bootstrap config database deploy public resources routes tests composer.json composer.lock docker-compose.yml docker-compose.oracle.yml .env.example manifest.json README.md; do
  [[ -e "$PROJECT_DIR/$relative" ]] && SOURCE_PATHS+=("$relative")
done
if [[ "${#SOURCE_PATHS[@]}" -eq 0 ]]; then
  echo "No application source paths were found; refusing a configuration-only backup." >&2
  exit 5
fi
tar -czf "$WORK_DIR/source-code.tar.gz" -C "$PROJECT_DIR" "${SOURCE_PATHS[@]}"
GIT_COMMIT="$(git -C "$PROJECT_DIR" rev-parse HEAD 2>/dev/null || true)"
if [[ -s "$PROJECT_DIR/manifest.json" ]]; then
  RELEASE_COMMIT="$(sed -n 's/.*"commit"[[:space:]]*:[[:space:]]*"\([0-9a-f]\{40\}\)".*/\1/p' "$PROJECT_DIR/manifest.json" | head -n1)"
  [[ -z "$RELEASE_COMMIT" ]] || GIT_COMMIT="$RELEASE_COMMIT"
fi
GIT_COMMIT="${GIT_COMMIT:-unknown}"
printf 'created_at_utc=%s\nhost=%s\ngit_commit=%s\n' "$STAMP" "$HOST" "$GIT_COMMIT" > "$WORK_DIR/release.txt"
(
  cd "$WORK_DIR"
  sha256sum postgres.dump storage.tar.gz account-archives.tar.gz redis-data.tar.gz source-code.tar.gz deployment.env docker-compose.yml docker-compose.oracle.yml release.txt > SHA256SUMS
)
tar -czf "$WORK_DIR/$BASENAME.tar.gz" -C "$WORK_DIR" postgres.dump storage.tar.gz account-archives.tar.gz redis-data.tar.gz source-code.tar.gz deployment.env docker-compose.yml docker-compose.oracle.yml release.txt SHA256SUMS
tar -tzf "$WORK_DIR/$BASENAME.tar.gz" >/dev/null

echo "Encrypting backup with the configured age recipient..."
age -r "$ANERP_BACKUP_AGE_RECIPIENT" -o "$OUTPUT_TMP" "$WORK_DIR/$BASENAME.tar.gz"
[[ -s "$OUTPUT_TMP" ]] || { echo "Encrypted appliance backup is empty." >&2; exit 6; }
mv -f "$OUTPUT_TMP" "$OUTPUT_FILE"
OUTPUT_TMP=""
(
  cd "$DESTINATION"
  sha256sum "$BASENAME.tar.gz.age" > "$BASENAME.tar.gz.age.sha256"
)
chmod 0600 "$OUTPUT_FILE" "$OUTPUT_FILE.sha256"

while IFS= read -r -d '' old_file; do
  rm -f -- "$old_file" "$old_file.sha256"
done < <(find "$DESTINATION" -maxdepth 1 -type f -name 'anerp-appliance-*.tar.gz.age' -mtime "+$KEEP_DAYS" -print0)

echo "Encrypted appliance backup created: $OUTPUT_FILE"
echo "SHA-256 manifest: $OUTPUT_FILE.sha256"
echo "Retention: $KEEP_DAYS days"
echo "The age private identity must be retained separately from this backup destination."
