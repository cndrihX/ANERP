#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

# Safe, idempotent preparation for the replacement Oracle VM.
# This prepares host persistence, PostgreSQL, Redis, local backups and images.
# It deliberately does NOT activate the ANERP licence, migrate the schema,
# create a company/admin, or start the application-facing services.

[[ "$EUID" -eq 0 ]] || { echo "Run this script with sudo/root." >&2; exit 2; }

RELEASE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
ROOT="/opt/anerp"
ENV_FILE="$ROOT/.env"
RELEASE_ID="$(basename "$RELEASE_DIR")"

[[ "$RELEASE_DIR" == "$ROOT"/releases/* ]] || {
  echo "Refusing to prepare a release outside $ROOT/releases." >&2
  exit 2
}
[[ "$RELEASE_ID" =~ ^[0-9a-f]{12}$ ]] || {
  echo "Release directory name must be a 12-character commit ID." >&2
  exit 2
}
[[ -f "$RELEASE_DIR/manifest.json" && -f "$RELEASE_DIR/.env.example" ]] || {
  echo "Release manifest or .env.example is missing." >&2
  exit 2
}
[[ "$(hostname -s)" == "anerp-linux" ]] || {
  echo "Unexpected Oracle host; refusing to modify this machine." >&2
  exit 2
}
[[ "$(uname -m)" == "x86_64" ]] || { echo "Expected x86_64 architecture." >&2; exit 2; }

python3 - "$RELEASE_DIR/manifest.json" "$RELEASE_ID" <<'PY'
import json, re, sys
with open(sys.argv[1], encoding="utf-8") as f:
    data = json.load(f)
commit = data.get("commit", "")
if data.get("repository") != "cndrihX/ANERP":
    raise SystemExit("Release manifest repository mismatch.")
if not re.fullmatch(r"[0-9a-f]{40}", commit) or commit[:12] != sys.argv[2]:
    raise SystemExit("Release manifest commit does not match release directory.")
PY

MEM_KB="$(awk '/MemTotal:/ {print $2}' /proc/meminfo)"
DISK_KB="$(df -Pk / | awk 'NR==2 {print $4}')"
(( MEM_KB >= 6291456 )) || { echo "At least 6 GiB RAM is required for this runtime plan." >&2; exit 3; }
(( DISK_KB >= 15728640 )) || { echo "At least 15 GiB free root disk is required." >&2; exit 3; }
systemctl is-active --quiet docker || { echo "Docker service is not active." >&2; exit 3; }
docker compose version >/dev/null

# Never overwrite an existing environment file. Generate it once with fresh
# secrets; later releases reuse the same root-owned file via a symlink.
if [[ ! -e "$ENV_FILE" && ! -L "$ENV_FILE" ]]; then
  command -v openssl >/dev/null
  command -v python3 >/dev/null
  DB_SECRET="$(openssl rand -hex 32)"
  APP_KEY_VALUE="base64:$(openssl rand -base64 32 | tr -d '\n')"
  export DB_SECRET APP_KEY_VALUE ENV_FILE RELEASE_DIR
  [[ -d "$ROOT" && ! -L "$ROOT" ]] || {
    echo "Expected existing deployment root $ROOT; refusing to create or change it." >&2
    exit 4
  }
  python3 <<'PY'
import os
from pathlib import Path

source = Path(os.environ["RELEASE_DIR"]) / ".env.example"
target = Path(os.environ["ENV_FILE"])
if target.exists() or target.is_symlink():
    raise SystemExit("Environment appeared during setup; refusing to overwrite it.")
values = {
    "APP_NAME": "ANERP",
    "APP_ENV": "production",
    "APP_KEY": os.environ["APP_KEY_VALUE"],
    "APP_DEBUG": "false",
    "DB_PASSWORD": os.environ["DB_SECRET"],
    "POSTGRES_PASSWORD": os.environ["DB_SECRET"],
    "ANERP_POSTGRES_DATA_PATH": "/var/lib/anerp/postgres",
    "ANERP_REDIS_DATA_PATH": "/var/lib/anerp/redis",
    "ANERP_STORAGE_DATA_PATH": "/opt/anerp/shared/storage",
    "ANERP_ARCHIVE_HOST_PATH": "/opt/anerp/shared/account-archives",
    "ANERP_HOST_LOG_SNAPSHOT_PATH": "/opt/anerp/logs/host-snapshots",
}
lines = source.read_text(encoding="utf-8").splitlines()
seen = set()
output = []
for line in lines:
    if "=" in line and not line.lstrip().startswith("#"):
        key = line.split("=", 1)[0]
        if key in values:
            output.append(f"{key}={values[key]}")
            seen.add(key)
            continue
    output.append(line)
for key, value in values.items():
    if key not in seen:
        output.append(f"{key}={value}")
target.write_text("\n".join(output) + "\n", encoding="utf-8")
target.chmod(0o600)
PY
  chown root:root "$ENV_FILE"
  echo "Generated a production-mode environment and unique application/database secrets."
else
  [[ -f "$ENV_FILE" && ! -L "$ENV_FILE" ]] || {
    echo "Existing environment path is not a regular file; refusing to continue." >&2
    exit 4
  }
  chmod 0600 "$ENV_FILE"
  chown root:root "$ENV_FILE"
  python3 - "$ENV_FILE" <<'PY'
import sys
from pathlib import Path
data = {}
for line in Path(sys.argv[1]).read_text(encoding="utf-8").splitlines():
    if "=" in line and not line.lstrip().startswith("#"):
        k, v = line.split("=", 1)
        data[k] = v.strip().strip('"').strip("'")
required = ["APP_KEY", "DB_PASSWORD", "POSTGRES_PASSWORD", "POSTGRES_DB", "POSTGRES_USER",
            "ANERP_POSTGRES_DATA_PATH", "ANERP_REDIS_DATA_PATH", "ANERP_STORAGE_DATA_PATH",
            "ANERP_ARCHIVE_HOST_PATH", "ANERP_HOST_LOG_SNAPSHOT_PATH"]
missing = [k for k in required if not data.get(k)]
if missing:
    raise SystemExit("Existing .env is missing required settings: " + ", ".join(missing))
if data["DB_PASSWORD"] != data["POSTGRES_PASSWORD"]:
    raise SystemExit("DB_PASSWORD and POSTGRES_PASSWORD do not match.")
if data["APP_ENV"] != "production" or data["APP_DEBUG"].lower() != "false":
    raise SystemExit("Existing .env must have APP_ENV=production and APP_DEBUG=false.")
if any("REPLACE_WITH_" in data[k] for k in ["APP_KEY", "DB_PASSWORD", "POSTGRES_PASSWORD"]):
    raise SystemExit("Existing .env still contains placeholder secrets.")
PY
  echo "Reusing the existing protected environment file; no secrets were regenerated."
fi

# The release-local .env points to the shared root-owned environment.
if [[ -L "$RELEASE_DIR/.env" ]]; then
  [[ "$(readlink -f "$RELEASE_DIR/.env")" == "$(realpath "$ENV_FILE")" ]] || {
    echo "Release .env symlink points somewhere unexpected." >&2
    exit 4
  }
elif [[ -e "$RELEASE_DIR/.env" ]]; then
  echo "Release contains a real .env file; refusing to replace it." >&2
  exit 4
else
  ln -s "$ENV_FILE" "$RELEASE_DIR/.env"
fi

# Read the fixed paths from the root-owned environment, not from user input.
POSTGRES_PATH="/var/lib/anerp/postgres"
REDIS_PATH="/var/lib/anerp/redis"
STORAGE_PATH="/opt/anerp/shared/storage"
ARCHIVE_PATH="/opt/anerp/shared/account-archives"
HOST_LOG_PATH="/opt/anerp/logs/host-snapshots"
BACKUP_PATH="/opt/anerp/backups/postgres"

python3 - "$ENV_FILE" <<'PY'
import sys
from pathlib import Path
values = {}
for line in Path(sys.argv[1]).read_text(encoding="utf-8").splitlines():
    if "=" in line and not line.lstrip().startswith("#"):
        k, v = line.split("=", 1)
        values[k] = v.strip().strip('"').strip("'")
expected = {
    "ANERP_POSTGRES_DATA_PATH": "/var/lib/anerp/postgres",
    "ANERP_REDIS_DATA_PATH": "/var/lib/anerp/redis",
    "ANERP_STORAGE_DATA_PATH": "/opt/anerp/shared/storage",
    "ANERP_ARCHIVE_HOST_PATH": "/opt/anerp/shared/account-archives",
    "ANERP_HOST_LOG_SNAPSHOT_PATH": "/opt/anerp/logs/host-snapshots",
}
for key, value in expected.items():
    if values.get(key) != value:
        raise SystemExit(f"{key} must be {value}; refusing an unexpected bind mount.")
PY

docker pull postgres:17-alpine
docker pull redis:7-alpine
PG_UID="$(docker run --rm --entrypoint sh postgres:17-alpine -c 'id -u postgres')"
PG_GID="$(docker run --rm --entrypoint sh postgres:17-alpine -c 'id -g postgres')"
REDIS_UID="$(docker run --rm --entrypoint sh redis:7-alpine -c 'id -u redis')"
REDIS_GID="$(docker run --rm --entrypoint sh redis:7-alpine -c 'id -g redis')"

prepare_data_dir() {
  local path="$1" uid="$2" gid="$3" mode="$4"
  [[ ! -L "$path" ]] || { echo "Refusing symlinked persistent path: $path" >&2; return 1; }
  if [[ -e "$path" && ! -d "$path" ]]; then
    echo "Persistent path exists but is not a directory: $path" >&2
    return 1
  fi
  local fresh=0
  if [[ ! -d "$path" ]]; then
    install -d -o "$uid" -g "$gid" -m "$mode" "$path"
    fresh=1
  else
    if [[ -z "$(find "$path" -mindepth 1 -maxdepth 1 -print -quit)" ]]; then
      chown "$uid:$gid" "$path"
      chmod "$mode" "$path"
      fresh=1
    fi
  fi
  if (( fresh == 0 )); then
    [[ "$(stat -c %u "$path")" == "$uid" && "$(stat -c %g "$path")" == "$gid" ]] || {
      echo "Existing non-empty directory has unexpected ownership: $path" >&2
      return 1
    }
  fi
}

prepare_data_dir "$POSTGRES_PATH" "$PG_UID" "$PG_GID" 0700
prepare_data_dir "$REDIS_PATH" "$REDIS_UID" "$REDIS_GID" 0700
prepare_data_dir "$STORAGE_PATH" 33 33 0770
prepare_data_dir "$ARCHIVE_PATH" 33 33 0700
prepare_data_dir "$HOST_LOG_PATH" 0 33 0750

# Rocky Linux normally runs SELinux in Enforcing mode. Docker bind-backed
# volumes need a persistent container_file_t label, not just Unix ownership.
SELINUX_MODE="$(getenforce 2>/dev/null || echo Disabled)"
if [[ "$SELINUX_MODE" != "Disabled" ]]; then
  command -v semanage >/dev/null 2>&1 || {
    echo "SELinux is $SELINUX_MODE but semanage is missing; refusing unlabeled container mounts." >&2
    exit 4
  }
  command -v restorecon >/dev/null 2>&1 || {
    echo "SELinux is $SELINUX_MODE but restorecon is missing; refusing unlabeled container mounts." >&2
    exit 4
  }
  label_container_path() {
    local path="$1" rule
    rule="${path}(/.*)?"
    if ! semanage fcontext -a -t container_file_t "$rule" >/dev/null 2>&1; then
      semanage fcontext -m -t container_file_t "$rule"
    fi
    restorecon -RF "$path"
  }
  for path in "$POSTGRES_PATH" "$REDIS_PATH" "$STORAGE_PATH" "$ARCHIVE_PATH" "$HOST_LOG_PATH"; do
    label_container_path "$path"
  done
  echo "SELINUX_MODE=$SELINUX_MODE"
  echo "SELINUX_CONTAINER_MOUNTS=LABELED_PERSISTENTLY"
else
  echo "SELINUX_MODE=Disabled"
fi

# Laravel's framework directories must exist before the bind mount hides the image's
# empty storage tree. Existing data is preserved; ownership is checked, not reset.
for relative in app app/public app/private app/private/backups framework framework/cache framework/sessions framework/views logs; do
  path="$STORAGE_PATH/$relative"
  [[ ! -L "$path" ]] || { echo "Refusing symlink inside persistent storage: $path" >&2; exit 4; }
  if [[ ! -d "$path" ]]; then
    install -d -o 33 -g 33 -m 0770 "$path"
  elif [[ "$(stat -c %u "$path")" != "33" || "$(stat -c %g "$path")" != "33" ]]; then
    if [[ -z "$(find "$path" -mindepth 1 -maxdepth 1 -print -quit)" ]]; then
      chown 33:33 "$path"
      chmod 0770 "$path"
    else
      echo "Existing Laravel storage directory has unexpected ownership: $path" >&2
      exit 4
    fi
  fi
done
install -d -o root -g root -m 0700 "$BACKUP_PATH"

COMPOSE=(
  docker compose
  --project-name anerp
  --project-directory "$RELEASE_DIR"
  --env-file "$ENV_FILE"
  --file "$RELEASE_DIR/docker-compose.yml"
  --file "$RELEASE_DIR/docker-compose.oracle.yml"
)

"${COMPOSE[@]}" config --quiet
"${COMPOSE[@]}" up -d --no-build db redis

wait_healthy() {
  local service="$1" id status
  id="$("${COMPOSE[@]}" ps -q "$service")"
  [[ -n "$id" ]] || { echo "Compose did not create service $service." >&2; return 1; }
  for _ in $(seq 1 90); do
    status="$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$id")"
    [[ "$status" == "healthy" ]] && return 0
    [[ "$status" == "unhealthy" ]] && break
    sleep 2
  done
  echo "Service $service failed to become healthy; recent logs follow." >&2
  "${COMPOSE[@]}" logs --tail=100 "$service" >&2 || true
  return 1
}
wait_healthy db
wait_healthy redis

DB_PROBE="$("${COMPOSE[@]}" exec -T db sh -lc 'PGPASSWORD="$POSTGRES_PASSWORD" psql -h 127.0.0.1 -U "$POSTGRES_USER" -d "$POSTGRES_DB" -v ON_ERROR_STOP=1 -Atqc "SELECT 1"')"
[[ "$DB_PROBE" == "1" ]] || { echo "PostgreSQL authenticated query failed." >&2; exit 5; }
REDIS_PROBE="$("${COMPOSE[@]}" exec -T redis redis-cli ping)"
[[ "$REDIS_PROBE" == "PONG" ]] || { echo "Redis health query failed." >&2; exit 5; }

# Atomically make this prepared source the current release. No app process is started.
CURRENT="$ROOT/current"
PREVIOUS="$ROOT/previous"
if [[ -e "$CURRENT" && ! -L "$CURRENT" ]]; then
  echo "$CURRENT exists but is not a symlink; refusing to replace it." >&2
  exit 5
fi
if [[ -L "$CURRENT" ]]; then
  OLD="$(readlink -f "$CURRENT")"
  case "$OLD" in "$ROOT"/releases/*) ;; *) echo "Current release points outside releases." >&2; exit 5 ;; esac
  if [[ "$OLD" != "$RELEASE_DIR" ]]; then
    if [[ -e "$PREVIOUS" && ! -L "$PREVIOUS" ]]; then
      echo "$PREVIOUS exists but is not a symlink; refusing to replace it." >&2
      exit 5
    fi
    TEMP_PREVIOUS="$ROOT/.previous.$$"
    ln -s "$OLD" "$TEMP_PREVIOUS"
    mv -Tf "$TEMP_PREVIOUS" "$PREVIOUS"
  fi
fi
TEMP_CURRENT="$ROOT/.current.$$"
ln -s "$RELEASE_DIR" "$TEMP_CURRENT"
mv -Tf "$TEMP_CURRENT" "$CURRENT"

# Install daily local backup automation. This is not an off-host backup.
install -o root -g root -m 0700 "$RELEASE_DIR/deploy/oracle-postgres-backup.sh" /usr/local/sbin/anerp-postgres-backup
install -o root -g root -m 0644 "$RELEASE_DIR/deploy/systemd/oracle-postgres-backup.service" /etc/systemd/system/anerp-postgres-backup.service
install -o root -g root -m 0644 "$RELEASE_DIR/deploy/systemd/oracle-postgres-backup.timer" /etc/systemd/system/anerp-postgres-backup.timer
systemctl daemon-reload

# First verified database snapshot, then isolated restore smoke test.
/usr/local/sbin/anerp-postgres-backup
LATEST_BACKUP="$(find "$BACKUP_PATH" -maxdepth 1 -type f -name 'anerp-postgres-*.dump' -printf '%T@ %p\n' | sort -nr | head -n1 | cut -d' ' -f2-)"
[[ -n "$LATEST_BACKUP" && -s "$LATEST_BACKUP" ]]
(cd "$BACKUP_PATH" && sha256sum --check "$(basename "$LATEST_BACKUP").sha256")

RESTORE_CONTAINER="anerp-pg-restore-check-$(date +%s)-$$"
RESTORE_PASSWORD="$(openssl rand -hex 32)"
cleanup_restore() { docker rm -f "$RESTORE_CONTAINER" >/dev/null 2>&1 || true; }
trap cleanup_restore EXIT
docker run --detach --network none --name "$RESTORE_CONTAINER" \
  --env POSTGRES_PASSWORD="$RESTORE_PASSWORD" postgres:17-alpine >/dev/null
READY=0
for _ in $(seq 1 60); do
  if docker exec --env PGPASSWORD="$RESTORE_PASSWORD" "$RESTORE_CONTAINER" pg_isready -U postgres -d postgres >/dev/null 2>&1; then
    READY=1
    break
  fi
  sleep 2
done
[[ "$READY" == "1" ]] || { echo "Disposable PostgreSQL restore target did not become ready." >&2; exit 6; }
docker cp "$LATEST_BACKUP" "$RESTORE_CONTAINER:/tmp/anerp-restore.dump" >/dev/null
docker exec "$RESTORE_CONTAINER" pg_restore --list /tmp/anerp-restore.dump >/dev/null
docker exec --env PGPASSWORD="$RESTORE_PASSWORD" "$RESTORE_CONTAINER" createdb -U postgres anerp_restore_check
docker exec --env PGPASSWORD="$RESTORE_PASSWORD" "$RESTORE_CONTAINER" pg_restore \
  -U postgres --dbname=anerp_restore_check --no-owner --no-acl \
  --single-transaction --exit-on-error /tmp/anerp-restore.dump
docker rm -f "$RESTORE_CONTAINER" >/dev/null
trap - EXIT

systemctl enable --now anerp-postgres-backup.timer
"${COMPOSE[@]}" build app web

RUNNING_SERVICES="$("${COMPOSE[@]}" ps --services --status running)"
while IFS= read -r service; do
  [[ -z "$service" || "$service" == "db" || "$service" == "redis" ]] || {
    echo "Unexpected application service is already running: $service" >&2
    exit 7
  }
done <<< "$RUNNING_SERVICES"

echo "ORACLE_RUNTIME_PREPARATION=PASS"
echo "RELEASE_ID=$RELEASE_ID"
echo "POSTGRESQL=HEALTHY_AUTHENTICATED"
echo "REDIS=HEALTHY"
echo "PERSISTENT_DATA_PATHS=PREPARED_ON_BOOT_VOLUME"
echo "LOCAL_DATABASE_BACKUP=VERIFIED"
echo "ISOLATED_DATABASE_RESTORE_SMOKE=PASS"
echo "DAILY_LOCAL_BACKUP_TIMER=ENABLED"
echo "APPLICATION_IMAGES=BUILT"
echo "APPLICATION_SERVICES=NOT_STARTED"
echo "LICENCE_ACTIVATION=NOT_RUN"
echo "DATABASE_MIGRATIONS=NOT_RUN"
echo "COMPANY_OR_ADMIN_CREATION=NOT_RUN"
echo "PUBLIC_INGRESS_OR_TLS=NOT_CHANGED"
echo "OFF_HOST_BACKUP=NOT_CONFIGURED_REQUIRES_SEPARATE_MOUNT_AND_AGE_RECIPIENT"
