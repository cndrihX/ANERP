#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

[[ "$EUID" -eq 0 ]] || { echo "Run the installer with sudo/root." >&2; exit 2; }
ROOT="/opt/anerp"
RELEASE="$(readlink -f "$ROOT/current" 2>/dev/null || true)"
case "$RELEASE" in "$ROOT"/releases/*) ;; *) echo "A valid /opt/anerp/current release is required." >&2; exit 2 ;; esac

bash "$RELEASE/deploy/offhost-backup-preflight.sh"

install -o root -g root -m 0644 "$RELEASE/deploy/systemd/anerp-appliance-backup.service" /etc/systemd/system/anerp-appliance-backup.service
install -o root -g root -m 0644 "$RELEASE/deploy/systemd/anerp-appliance-backup.timer" /etc/systemd/system/anerp-appliance-backup.timer
systemctl daemon-reload
systemctl enable --now anerp-appliance-backup.timer

if ! systemctl start anerp-appliance-backup.service; then
  systemctl disable --now anerp-appliance-backup.timer >/dev/null 2>&1 || true
  echo "Initial off-host backup failed; the timer has been disabled. Review journalctl before retrying." >&2
  journalctl -u anerp-appliance-backup.service -n 80 --no-pager >&2 || true
  exit 1
fi

CONFIG_FILE="/etc/anerp/backup.env"
DESTINATION="$(awk -F= '$1=="ANERP_BACKUP_DESTINATION" {print substr($0,index($0,"=")+1); exit}' "$CONFIG_FILE")"
mapfile -t backups < <(find "$DESTINATION" -maxdepth 1 -type f -name 'anerp-appliance-*.tar.gz.age' -printf '%T@ %p\\n' | sort -nr | cut -d' ' -f2-)
(("\${#backups[@]}" > 0)) || { echo "Backup service completed without a package." >&2; exit 1; }
LATEST="\${backups[0]}"
[[ -s "$LATEST" && -s "$LATEST.sha256" ]]
(cd "$DESTINATION" && sha256sum --check "$(basename "$LATEST").sha256")
systemctl is-enabled --quiet anerp-appliance-backup.timer
systemctl is-active --quiet anerp-appliance-backup.timer
stat -c 'OFFHOST_BACKUP_FILE=%n SIZE_BYTES=%s' "$LATEST"
echo "OFFHOST_BACKUP_INITIAL_RUN=PASS"
echo "OFFHOST_BACKUP_TIMER=ENABLED_AND_ACTIVE"
echo "OFFHOST_BACKUP_ENCRYPTION=AGE"
echo "KEEP_PRIVATE_IDENTITY=OUTSIDE_ORACLE_VM"
echo "A separate isolated restore verification is still required."
