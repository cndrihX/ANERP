#!/usr/bin/env bash
set -Eeuo pipefail

SOURCE_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TMP_ROOT="$(mktemp -d)"
trap 'rm -rf "$TMP_ROOT"' EXIT
PROJECT="$TMP_ROOT/project"
MOCK_BIN="$TMP_ROOT/mock-bin"
PACKAGE="$TMP_ROOT/package"
IDENTITY="$TMP_ROOT/age-identity.txt"
BACKUP_DIR="$TMP_ROOT/backups"
EVIDENCE="$TMP_ROOT/evidence"
mkdir -p "$PROJECT/deploy" "$MOCK_BIN" "$PACKAGE" "$BACKUP_DIR"
cp "$SOURCE_ROOT/deploy/restore-appliance-backup.sh" "$PROJECT/deploy/restore-appliance-backup.sh"
printf 'age-test-private-identity\n' > "$IDENTITY"
printf 'postgres dump fixture\n' > "$PACKAGE/postgres.dump"
mkdir -p "$TMP_ROOT/storage" "$TMP_ROOT/archives" "$TMP_ROOT/redis" "$TMP_ROOT/source"
printf 'uploaded QA file\n' > "$TMP_ROOT/storage/qa.txt"
printf 'encrypted employee archive fixture\n' > "$TMP_ROOT/archives/user.enc"
printf 'redis fixture\n' > "$TMP_ROOT/redis/dump.rdb"
printf 'source fixture\n' > "$TMP_ROOT/source/README.md"
tar -czf "$PACKAGE/storage.tar.gz" -C "$TMP_ROOT/storage" .
tar -czf "$PACKAGE/account-archives.tar.gz" -C "$TMP_ROOT/archives" .
tar -czf "$PACKAGE/redis-data.tar.gz" -C "$TMP_ROOT/redis" .
tar -czf "$PACKAGE/source-code.tar.gz" -C "$TMP_ROOT/source" .
printf 'APP_KEY=encrypted-in-real-package\n' > "$PACKAGE/deployment.env"
printf 'services: {}\n' > "$PACKAGE/docker-compose.yml"
printf 'volumes: {}\n' > "$PACKAGE/docker-compose.oracle.yml"
printf 'created_at_utc=2026-12-11T00:00:00Z\n' > "$PACKAGE/release.txt"
(
  cd "$PACKAGE"
  sha256sum postgres.dump storage.tar.gz account-archives.tar.gz redis-data.tar.gz source-code.tar.gz deployment.env docker-compose.yml docker-compose.oracle.yml release.txt > SHA256SUMS
)
tar -czf "$BACKUP_DIR/anerp-appliance-ci-20261211T000000Z.tar.gz" -C "$PACKAGE" .
# The mock age wrapper copies the fixture tar; real appliance runs use real age encryption.
cp "$BACKUP_DIR/anerp-appliance-ci-20261211T000000Z.tar.gz" "$BACKUP_DIR/anerp-appliance-ci-20261211T000000Z.tar.gz.age"
(cd "$BACKUP_DIR" && sha256sum anerp-appliance-ci-20261211T000000Z.tar.gz.age > anerp-appliance-ci-20261211T000000Z.tar.gz.age.sha256)
BACKUP="$BACKUP_DIR/anerp-appliance-ci-20261211T000000Z.tar.gz.age"

cat > "$MOCK_BIN/age" <<'MOCK'
#!/usr/bin/env bash
set -Eeuo pipefail
[[ "${1:-}" == "-d" && "${2:-}" == "-i" && -n "${3:-}" && "${4:-}" == "-o" && -n "${5:-}" && -n "${6:-}" ]]
cp "$6" "$5"
MOCK
chmod +x "$MOCK_BIN/age"

cat > "$MOCK_BIN/docker" <<'MOCK'
#!/usr/bin/env bash
set -Eeuo pipefail
command="${1:-}"
shift || true
case "$command" in
  run)
    [[ "$*" == *"--network none"* && "$*" == *"postgres:17-alpine"* ]]
    printf 'mock-container-id\n'
    ;;
  exec)
    # Skip the environment option and container name.
    [[ "${1:-}" == "--env" ]] && shift 2
    [[ -n "${1:-}" ]] && shift
    case "${1:-}" in
      pg_isready|pg_restore|createdb) exit 0 ;;
      psql)
        if [[ "$*" == *"FROM migrations"* ]]; then printf '12\n'; else printf '42\n'; fi
        ;;
      *) echo "Unexpected docker exec command: $*" >&2; exit 91 ;;
    esac
    ;;
  cp)
    exit 0
    ;;
  rm)
    exit 0
    ;;
  *)
    echo "Unexpected docker command: $command $*" >&2
    exit 92
    ;;
esac
MOCK
chmod +x "$MOCK_BIN/docker"

export PATH="$MOCK_BIN:$PATH"
ANERP_RESTORE_BACKUP="$BACKUP" \
ANERP_BACKUP_AGE_IDENTITY_FILE="$IDENTITY" \
ANERP_RESTORE_EVIDENCE_DIR="$EVIDENCE" \
ANERP_RESTORE_CONFIRMATION="VERIFY ANERP BACKUP IN ISOLATED POSTGRESQL" \
  bash "$PROJECT/deploy/restore-appliance-backup.sh"

grep -q '^postgres_restore=passed$' "$EVIDENCE/verification-report.txt"
grep -q '^live_erp_database=not_touched$' "$EVIDENCE/verification-report.txt"
if ANERP_RESTORE_BACKUP="$BACKUP" ANERP_BACKUP_AGE_IDENTITY_FILE="$IDENTITY" ANERP_RESTORE_EVIDENCE_DIR="$TMP_ROOT/blocked" ANERP_RESTORE_CONFIRMATION="RESTORE PRODUCTION" bash "$PROJECT/deploy/restore-appliance-backup.sh"; then
  echo "Unsafe confirmation was unexpectedly accepted." >&2
  exit 1
fi
echo "Isolated appliance restore verifier smoke test passed (mock age and Docker; no real decryption or PostgreSQL restore)."
