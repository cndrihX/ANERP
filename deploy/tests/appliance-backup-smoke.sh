#!/usr/bin/env bash
set -Eeuo pipefail

SOURCE_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TMP_ROOT="$(mktemp -d)"
trap 'rm -rf "$TMP_ROOT"' EXIT
PROJECT="$TMP_ROOT/project"
MOCK_BIN="$TMP_ROOT/mock-bin"
STORAGE_FIXTURE="$TMP_ROOT/storage"
REDIS_FIXTURE="$TMP_ROOT/redis"
ARCHIVE_FIXTURE="$TMP_ROOT/archives"
DESTINATION="$TMP_ROOT/off-appliance-share"
EXTRACTED="$TMP_ROOT/extracted"
mkdir -p "$PROJECT/deploy" "$PROJECT/config" "$MOCK_BIN" "$STORAGE_FIXTURE/app/public" "$REDIS_FIXTURE" "$ARCHIVE_FIXTURE" "$DESTINATION" "$EXTRACTED"

cp "$SOURCE_ROOT/deploy/backup-appliance.sh" "$PROJECT/deploy/backup-appliance.sh"
printf 'APP_KEY=base64:ci-only-placeholder\nDB_PASSWORD=ci-only-password\n' > "$PROJECT/.env"
printf 'services: {}\n' > "$PROJECT/docker-compose.yml"
printf 'volumes: {}\n' > "$PROJECT/docker-compose.oracle.yml"
printf '{"repository":"cndrihX/ANERP","commit":"0123456789abcdef0123456789abcdef01234567"}\n' > "$PROJECT/manifest.json"
printf 'public-key-test-only\n' > "$PROJECT/config/anerp-license-public-key.pem"
printf 'uploaded QA document\n' > "$STORAGE_FIXTURE/app/public/qa-document.txt"
printf 'redis snapshot fixture\n' > "$REDIS_FIXTURE/dump.rdb"
printf 'encrypted account archive fixture\n' > "$ARCHIVE_FIXTURE/former-user.json.gz.enc"
chmod 0600 "$PROJECT/.env"

cat > "$MOCK_BIN/docker" <<'MOCK'
#!/usr/bin/env bash
set -Eeuo pipefail
ARGS="$*"
case "$ARGS" in
  "compose ps --services --status running")
    printf 'app\ndb\nredis\n'
    ;;
  *"exec -T db sh -lc"*)
    printf 'mock-postgresql-custom-dump-bytes\n'
    ;;
  *"exec -T app tar"*)
    if [[ "$ARGS" == *"-C /var/anerp-account-archives"* ]]; then
      "${ANERP_TEST_REAL_TAR:?}" -czf - -C "${ANERP_TEST_ARCHIVES:?}" .
    else
      "${ANERP_TEST_REAL_TAR:?}" -czf - -C "${ANERP_TEST_STORAGE:?}" .
    fi
    ;;
  *"exec -T redis redis-cli SAVE"*)
    printf 'OK\n'
    ;;
  *"exec -T redis tar"*)
    "${ANERP_TEST_REAL_TAR:?}" -czf - -C "${ANERP_TEST_REDIS:?}" .
    ;;
  *)
    echo "Unexpected docker invocation: $ARGS" >&2
    exit 90
    ;;
esac
MOCK
chmod +x "$MOCK_BIN/docker"

cat > "$MOCK_BIN/age" <<'MOCK'
#!/usr/bin/env bash
set -Eeuo pipefail
OUTPUT=""
INPUT=""
while (($#)); do
  case "$1" in
    -r) [[ $# -ge 2 ]] || exit 2; [[ "$2" == age1testrecipient ]] || exit 3; shift 2 ;;
    -o) [[ $# -ge 2 ]] || exit 2; OUTPUT="$2"; shift 2 ;;
    *) INPUT="$1"; shift ;;
  esac
done
[[ -n "$OUTPUT" && -s "$INPUT" ]] || exit 4
cp "$INPUT" "$OUTPUT"
MOCK
chmod +x "$MOCK_BIN/age"

export PATH="$MOCK_BIN:$PATH"
export ANERP_TEST_REAL_TAR="$(command -v tar)"
export ANERP_TEST_STORAGE="$STORAGE_FIXTURE"
export ANERP_TEST_REDIS="$REDIS_FIXTURE"
export ANERP_TEST_ARCHIVES="$ARCHIVE_FIXTURE"
ANERP_BACKUP_ALLOW_LOCAL=1 \
ANERP_BACKUP_DESTINATION="$DESTINATION" \
ANERP_BACKUP_AGE_RECIPIENT="age1testrecipient" \
ANERP_BACKUP_KEEP_DAYS=30 \
  bash "$PROJECT/deploy/backup-appliance.sh"

BACKUP="$(find "$DESTINATION" -maxdepth 1 -type f -name 'anerp-appliance-*.tar.gz.age' -print -quit)"
[[ -n "$BACKUP" && -s "$BACKUP" && -s "$BACKUP.sha256" ]]
(cd "$DESTINATION" && sha256sum --check "$(basename "$BACKUP").sha256")
"$ANERP_TEST_REAL_TAR" -xzf "$BACKUP" -C "$EXTRACTED"
(
  cd "$EXTRACTED"
  sha256sum --check SHA256SUMS
)
for component in postgres.dump storage.tar.gz account-archives.tar.gz redis-data.tar.gz source-code.tar.gz deployment.env docker-compose.yml docker-compose.oracle.yml release.txt SHA256SUMS; do
  [[ -s "$EXTRACTED/$component" ]] || { echo "Backup component is missing: $component" >&2; exit 1; }
done
grep -q '^git_commit=0123456789abcdef0123456789abcdef01234567$' "$EXTRACTED/release.txt"
echo "Appliance backup packaging smoke test passed (mock Docker and age; no real encryption or external transfer)."
