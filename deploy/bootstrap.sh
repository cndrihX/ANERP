#!/usr/bin/env bash
set -Eeuo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

command -v docker >/dev/null 2>&1 || { echo "Docker Engine is required." >&2; exit 1; }
docker compose version >/dev/null 2>&1 || { echo "Docker Compose v2 is required." >&2; exit 1; }
command -v openssl >/dev/null 2>&1 || { echo "OpenSSL is required." >&2; exit 1; }
command -v python3 >/dev/null 2>&1 || { echo "Python 3 is required." >&2; exit 1; }

if [[ ! -f .env ]]; then
  cp .env.example .env
  chmod 600 .env
  echo "Created .env from .env.example."
fi

# Prepare the optional external account archive directory. PHP-FPM runs as
# www-data (UID 33) in the OVA app container; the external archive option is
# writable only when the host bind-mount permissions grant that UID access.
ARCHIVE_HOST_PATH="$(grep -m1 '^ANERP_ARCHIVE_HOST_PATH=' .env | cut -d= -f2- || true)"
ARCHIVE_HOST_PATH="${ARCHIVE_HOST_PATH:-./data/account-archives}"
if [[ "$ARCHIVE_HOST_PATH" != /* ]]; then
  ARCHIVE_HOST_PATH="$ROOT_DIR/$ARCHIVE_HOST_PATH"
fi
mkdir -p "$ARCHIVE_HOST_PATH"
if [[ "$(id -u)" -eq 0 ]]; then
  chown 33:33 "$ARCHIVE_HOST_PATH"
  chmod 0700 "$ARCHIVE_HOST_PATH"
else
  echo "External archive path: $ARCHIVE_HOST_PATH"
  echo "Before selecting External in ANERP, ensure the host directory is writable by container UID 33 (www-data)."
fi

DB_SECRET="$(openssl rand -hex 32)"
export DB_SECRET
python3 - <<'PY'
import os
from pathlib import Path

path = Path(".env")
lines = path.read_text().splitlines()
values = {
    "DB_PASSWORD": os.environ["DB_SECRET"],
    "POSTGRES_PASSWORD": os.environ["DB_SECRET"],
}
for key, value in values.items():
    prefix = key + "="
    found = False
    for index, line in enumerate(lines):
        if line.startswith(prefix):
            if line.split("=", 1)[1].startswith("REPLACE_WITH_"):
                lines[index] = prefix + value
            found = True
            break
    if not found:
        lines.append(prefix + value)
path.write_text("\n".join(lines) + "\n")
path.chmod(0o600)
PY

if grep -Eq '^APP_KEY=$' .env; then
  echo "Building application image to generate the Laravel application key..."
  docker compose build app
  APP_KEY="$(docker compose run --rm --no-deps app php artisan key:generate --show | tail -n 1)"
  if [[ ! "$APP_KEY" =~ ^base64: ]]; then
    echo "Laravel did not return a valid APP_KEY; refusing to continue." >&2
    exit 1
  fi
  export APP_KEY
  python3 - <<'PY'
import os
from pathlib import Path

path = Path(".env")
lines = path.read_text().splitlines()
key = "APP_KEY="
for index, line in enumerate(lines):
    if line.startswith(key):
        lines[index] = key + os.environ["APP_KEY"]
        break
else:
    lines.append(key + os.environ["APP_KEY"])
path.write_text("\n".join(lines) + "\n")
path.chmod(0o600)
PY
fi

docker compose config --quiet

# Build only the application image, then require a live central licence check and
# acceptance of every current legal document before any application/database
# service is started. The test-only fixture is available only when APP_ENV=testing.
docker compose build app
APP_ENV_VALUE="$(grep -m1 '^APP_ENV=' .env | cut -d= -f2-)"
TEST_MODE_VALUE="$(grep -m1 '^ANERP_LICENSE_TEST_MODE=' .env | cut -d= -f2- || true)"
if [[ "$TEST_MODE_VALUE" == "true" ]]; then
  if [[ "$APP_ENV_VALUE" != "testing" ]]; then
    echo "ANERP_LICENSE_TEST_MODE is permitted only with APP_ENV=testing." >&2
    exit 1
  fi
  TEST_LICENSE_KEY="$(grep -m1 '^ANERP_TEST_LICENSE_KEY=' .env | cut -d= -f2-)"
  TEST_ACCEPTED_BY="$(grep -m1 '^ANERP_TEST_ACCEPTED_BY=' .env | cut -d= -f2-)"
  if [[ -z "$TEST_LICENSE_KEY" || -z "$TEST_ACCEPTED_BY" ]]; then
    echo "The isolated CI licensing fixture is missing its test key or acceptance contact." >&2
    exit 1
  fi
  docker compose run --rm --no-deps app php artisan anerp:license-activate --key="$TEST_LICENSE_KEY" --accepted-by="$TEST_ACCEPTED_BY" --accept-current-terms
else
  docker compose run --rm --no-deps app php artisan anerp:license-activate
fi

# A rejected, expired or unreachable activation stops here; the OVA remains
# unconfigured and no local company or administrator has been created.
docker compose up -d --build
docker compose exec -T app php artisan migrate --force

# Create the initial licensed company, first operating location and company-wide owner
# after the company subscription is active and the database migrations have succeeded.
docker compose exec app php artisan anerp:install-admin

echo "ANERP containers are running. Confirm the VM firewall, HTTPS/VPN, SMTP, monitoring and off-host backups before production use."
