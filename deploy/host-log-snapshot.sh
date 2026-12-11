#!/usr/bin/env bash
set -Eeuo pipefail

# Run from the ANERP checkout on the Ubuntu OVA guest as root.
# This script is read-only with respect to the host and containers; it creates
# redacted, bounded snapshots for the Company Admin log viewer.
if [[ "$(id -u)" -ne 0 ]]; then
  echo "Run this snapshot as root (for example: sudo bash deploy/host-log-snapshot.sh)." >&2
  exit 1
fi

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$PROJECT_DIR"

SNAPSHOT_DIR="${ANERP_HOST_LOG_SNAPSHOT_PATH:-$PROJECT_DIR/data/host-logs}"
SINCE="${ANERP_HOST_LOG_SINCE:-24 hours ago}"
TAIL_LINES="${ANERP_HOST_LOG_LINES:-500}"
if ! [[ "$TAIL_LINES" =~ ^[0-9]+$ ]] || (( TAIL_LINES < 50 || TAIL_LINES > 2000 )); then
  echo "ANERP_HOST_LOG_LINES must be between 50 and 2000." >&2
  exit 2
fi

install -d -o root -g 33 -m 0750 "$SNAPSHOT_DIR"
WORK_DIR="$(mktemp -d "$SNAPSHOT_DIR/.snapshot.XXXXXX")"
trap 'rm -rf "$WORK_DIR"' EXIT
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"

redact_file() {
  local file="$1"
  # This is a defensive scrub for common key/value log patterns. Access to the
  # snapshots remains restricted; this is not a guarantee that arbitrary
  # application log messages contain no personal or confidential data.
  sed -E -i 's/((password|passwd|token|secret|authorization|cookie|api[_-]?key|app[_-]?key|database[_-]?url)["=: ]+)("[^"]*"|[^ ,;]+)/\1[REDACTED]/Ig' "$file"
}

{
  echo "ANERP host/Docker log snapshot"
  echo "Generated (UTC): $STAMP"
  echo "Hostname: $(hostname --fqdn 2>/dev/null || hostname)"
  echo "Uptime: $(uptime -p 2>/dev/null || uptime)"
  echo
  echo "Disk usage:"
  df -h / /var/lib/docker 2>&1 || true
  echo
  echo "Compose services:"
  docker compose ps --no-trunc 2>&1 || true
} > "$WORK_DIR/host-operations.txt"

{
  echo
  echo "Guest network, DNS and time synchronisation:"
  echo "Addresses:"
  ip -brief address 2>&1 || true
  echo
  echo "Routes:"
  ip route 2>&1 || true
  echo
  if command -v timedatectl >/dev/null 2>&1; then
    timedatectl show -p Timezone -p NTP -p NTPSynchronized 2>&1 || true
  else
    echo "timedatectl is not installed."
  fi
  echo
  if command -v chronyc >/dev/null 2>&1; then
    echo "Chrony tracking:"
    chronyc tracking 2>&1 || true
    echo "Chrony sources:"
    chronyc sources -v 2>&1 | head -n 40 || true
  else
    echo "chronyc is not installed; consult timedatectl above."
  fi
  echo
  if command -v resolvectl >/dev/null 2>&1; then
    echo "Resolver status:"
    resolvectl status 2>&1 | head -n 100 || true
  fi
  echo
  DNS_TEST_NAME="${ANERP_HOST_STATUS_DNS_TEST_NAME:-pool.ntp.org}"
  echo "DNS lookup test for: $DNS_TEST_NAME"
  getent ahosts "$DNS_TEST_NAME" 2>&1 | head -n 10 || true
  DEFAULT_GATEWAY="$(ip route show default 2>/dev/null | awk 'NR == 1 { print $3 }')"
  if [[ -n "$DEFAULT_GATEWAY" ]]; then
    echo "Default gateway reachability ($DEFAULT_GATEWAY):"
    ping -c 2 -W 2 "$DEFAULT_GATEWAY" 2>&1 || true
  else
    echo "No default gateway route is configured."
  fi
} >> "$WORK_DIR/host-operations.txt"

docker compose logs --no-color --since="$SINCE" --tail="$TAIL_LINES" app web db redis worker scheduler \
  > "$WORK_DIR/host-docker-compose.log" 2>&1 || true

if command -v journalctl >/dev/null 2>&1; then
  journalctl -u docker.service -u containerd.service \
    --since="$SINCE" --no-pager -n "$TAIL_LINES" -o short-iso \
    > "$WORK_DIR/host-docker-journal.log" 2>&1 || true
else
  echo "journalctl is not installed on this OVA guest." > "$WORK_DIR/host-docker-journal.log"
fi

for file in "$WORK_DIR"/*.log "$WORK_DIR"/*.txt; do
  [[ -f "$file" ]] || continue
  redact_file "$file"
  chmod 0640 "$file"
  chown root:33 "$file"
done

for file in "$WORK_DIR"/*; do
  [[ -f "$file" ]] || continue
  base="$(basename "$file")"
  mv -f "$file" "$SNAPSHOT_DIR/$base"
done

chown root:33 "$SNAPSHOT_DIR"
chmod 0750 "$SNAPSHOT_DIR"
rmdir "$WORK_DIR"
trap - EXIT
echo "ANERP host log snapshots updated in $SNAPSHOT_DIR"
