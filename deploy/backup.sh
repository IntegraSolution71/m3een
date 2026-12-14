#!/usr/bin/env bash
# PostgreSQL backups with pgBackRest (phase 9). WAL is archived continuously
# by PostgreSQL itself (archive_command); this script takes the base backups.
# Cron (root) on the production server:
#   30 2 * * 0    /opt/m3een/backup.sh full
#   30 2 * * 1-6  /opt/m3een/backup.sh diff
#   15 6 * * *    /opt/m3een/backup.sh check
set -euo pipefail
cd "$(dirname "$0")"

kind="${1:-diff}"
pgbr() { docker compose exec -T -u postgres postgres pgbackrest --stanza=m3een "$@"; }

case "$kind" in
    stanza) pgbr stanza-create && pgbr check ;;
    full|diff|incr) pgbr --type="$kind" backup ;;
    check) pgbr check && pgbr info ;;
    *) echo "usage: backup.sh stanza|full|diff|incr|check"; exit 2 ;;
esac

# Optional: report to the monitoring service (a second heartbeat address).
if [ -n "${BACKUP_HEARTBEAT_URL:-}" ]; then
    curl -fsS -m 10 --retry 3 "$BACKUP_HEARTBEAT_URL" > /dev/null || true
fi
