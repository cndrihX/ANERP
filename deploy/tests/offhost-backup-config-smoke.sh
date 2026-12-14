#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "\${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

bash -n deploy/offhost-backup-preflight.sh
bash -n deploy/install-offhost-backup.sh
bash -n deploy/backup-appliance.sh
bash -n deploy/restore-appliance-backup.sh

grep -Fq 'ConditionPathIsExecutable=/opt/anerp/current/deploy/backup-appliance.sh' deploy/systemd/anerp-appliance-backup.service
grep -Fq 'WorkingDirectory=/opt/anerp/current' deploy/systemd/anerp-appliance-backup.service
grep -Fq 'ExecStart=/opt/anerp/current/deploy/backup-appliance.sh' deploy/systemd/anerp-appliance-backup.service
grep -Fq 'OnCalendar=*-*-* 15:00:00 UTC' deploy/systemd/anerp-appliance-backup.timer
grep -Fq 'docker-compose.oracle.yml' deploy/backup-appliance.sh
grep -Fq 'docker-compose.oracle.yml' deploy/restore-appliance-backup.sh
grep -Fq 'OFFHOST_BACKUP_PREFLIGHT=PASS' deploy/offhost-backup-preflight.sh
echo "Off-host backup service, timer, preflight and recovery-package configuration checks passed."
