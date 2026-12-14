#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

[[ "$EUID" -eq 0 ]] || { echo "Run this preflight with sudo/root." >&2; exit 2; }

ROOT="/opt/anerp"
CURRENT="$ROOT/current"
ENV_FILE="$ROOT/.env"
CONFIG_FILE="\${ANERP_BACKUP_CONFIG_FILE:-/etc/anerp/backup.env}"

fail() { echo "OFFHOST_BACKUP_PREFLIGHT=FAIL: $*" >&2; exit 1; }
[[ -L "$CURRENT" ]] || fail "current release symlink is missing."
RELEASE="$(readlink -f "$CURRENT" || true)"
case "$RELEASE" in "$ROOT"/releases/*) ;; *) fail "current release points outside /opt/anerp/releases." ;; esac
[[ -x "$RELEASE/deploy/backup-appliance.sh" ]] || fail "release backup script is missing or not executable."
[[ -f "$RELEASE/docker-compose.yml" && -f "$RELEASE/docker-compose.oracle.yml" ]] || fail "Compose files are incomplete."
[[ -f "$ENV_FILE" && ! -L "$ENV_FILE" ]] || fail "protected ANERP .env is missing."
[[ "$(stat -c '%U:%G:%a' "$ENV_FILE")" == "root:root:600" ]] || fail "ANERP .env must be root:root mode 0600."
[[ -f "$CONFIG_FILE" && ! -L "$CONFIG_FILE" ]] || fail "$CONFIG_FILE is missing or is a symlink."
[[ "$(stat -c '%U:%G:%a' "$CONFIG_FILE")" == "root:root:600" ]] || fail "$CONFIG_FILE must be root:root mode 0600."

DESTINATION=""
AGE_RECIPIENT=""
KEEP_DAYS="30"
ARCHIVE_CONTAINER_PATH="/var/anerp-account-archives"
declare -A seen=()
while IFS= read -r line || [[ -n "$line" ]]; do
  line="\${line%$'\\r'}"
  [[ -z "$line" || "$line" == \#* ]] && continue
  [[ "$line" =~ ^([A-Z0-9_]+)=(.*)$ ]] || fail "unsupported line in backup environment file."
  key="\${BASH_REMATCH[1]}"
  value="\${BASH_REMATCH[2]}"
  [[ -z "\${seen[$key]:-}" ]] || fail "duplicate setting $key in backup environment file."
  seen[$key]=1
  [[ "$value" != *$'\\n'* && "$value" != *$'\\r'* ]] || fail "newline in backup environment setting."
  case "$key" in
    ANERP_BACKUP_DESTINATION) DESTINATION="$value" ;;
    ANERP_BACKUP_AGE_RECIPIENT) AGE_RECIPIENT="$value" ;;
    ANERP_BACKUP_KEEP_DAYS) KEEP_DAYS="$value" ;;
    ANERP_BACKUP_ARCHIVE_CONTAINER_PATH) ARCHIVE_CONTAINER_PATH="$value" ;;
    *) fail "unexpected setting $key; private identities and credentials must never be stored on the VM." ;;
  esac
done < "$CONFIG_FILE"

[[ "$DESTINATION" == /* ]] || fail "ANERP_BACKUP_DESTINATION must be an absolute mounted path."
[[ "$AGE_RECIPIENT" =~ ^age1[a-z0-9]+$ ]] || fail "ANERP_BACKUP_AGE_RECIPIENT is missing or malformed."
[[ "$KEEP_DAYS" =~ ^[0-9]+$ ]] && (( KEEP_DAYS >= 1 && KEEP_DAYS <= 365 )) || fail "ANERP_BACKUP_KEEP_DAYS must be between 1 and 365."
[[ "$ARCHIVE_CONTAINER_PATH" == /* ]] || fail "ANERP_BACKUP_ARCHIVE_CONTAINER_PATH must be an absolute container path."

DESTINATION_REAL="$(realpath -e "$DESTINATION" 2>/dev/null || true)"
[[ -n "$DESTINATION_REAL" && -d "$DESTINATION_REAL" && ! -L "$DESTINATION" ]] || fail "backup destination must already exist as a real directory; this script will not create or format a volume."
case "$DESTINATION_REAL" in "$ROOT"|"$ROOT"/*) fail "backup destination is inside the ANERP application volume." ;; esac
MOUNT_TARGET="$(findmnt -n -o TARGET -T "$DESTINATION_REAL" 2>/dev/null || true)"
[[ -n "$MOUNT_TARGET" && "$MOUNT_TARGET" != "/" ]] || fail "backup destination is on the boot/root filesystem, not a separate mount."
[[ -w "$DESTINATION_REAL" ]] || fail "backup destination is not writable."

WRITE_PROBE="$(mktemp "$DESTINATION_REAL/.anerp-write-test.XXXXXXXX")" || fail "cannot write to the mounted backup destination."
rm -f -- "$WRITE_PROBE"

command -v age >/dev/null 2>&1 || fail "age is not installed on the Oracle VM."
AGE_PROBE="$(mktemp "\${TMPDIR:-/var/tmp}/anerp-age-recipient.XXXXXX")"
rm -f -- "$AGE_PROBE"
if ! printf 'ANERP age recipient preflight only\\n' | age -r "$AGE_RECIPIENT" -o "$AGE_PROBE" >/dev/null 2>&1; then
  rm -f -- "$AGE_PROBE"
  fail "age rejected the public recipient; no private identity is required on this VM."
fi
[[ -s "$AGE_PROBE" ]] || fail "age did not produce a validation ciphertext."
rm -f -- "$AGE_PROBE"

[[ -f "$RELEASE/deploy/systemd/anerp-appliance-backup.service" && -f "$RELEASE/deploy/systemd/anerp-appliance-backup.timer" ]] || fail "backup systemd unit files are missing."
APP_ENV_VALUE="$(awk -F= '$1=="APP_ENV" {print $2; exit}' "$ENV_FILE")"
APP_DEBUG_VALUE="$(awk -F= '$1=="APP_DEBUG" {print $2; exit}' "$ENV_FILE")"
[[ "$APP_ENV_VALUE" == production && "$APP_DEBUG_VALUE" == false ]] || fail "application environment must be production with APP_DEBUG=false."

COMPOSE=(docker compose --project-name anerp --project-directory "$RELEASE" --env-file "$ENV_FILE" --file "$RELEASE/docker-compose.yml" --file "$RELEASE/docker-compose.oracle.yml")
"\${COMPOSE[@]}" config --quiet || fail "Docker Compose configuration is invalid."
RUNNING="$("\${COMPOSE[@]}" ps --services --status running)"
for service in app db redis; do
  grep -Fxq "$service" <<< "$RUNNING" || fail "required Compose service $service is not running."
  id="$("\${COMPOSE[@]}" ps -q "$service")"
  [[ -n "$id" ]] || fail "Compose has no container for $service."
  health="$(docker inspect -f '{{.State.Health.Status}}' "$id" 2>/dev/null || true)"
  [[ "$health" == healthy ]] || fail "Compose service $service is not healthy."
done

echo "OFFHOST_DESTINATION_MOUNT=PASS"
echo "OFFHOST_AGE_RECIPIENT=VALIDATED_PUBLIC_KEY"
echo "OFFHOST_CONFIG_PERMISSIONS=PASS"
echo "APP_DB_REDIS_HEALTH=PASS"
echo "PRIVATE_AGE_IDENTITY_ON_VM=NOT_REQUIRED"
echo "OFFHOST_BACKUP_PREFLIGHT=PASS"
