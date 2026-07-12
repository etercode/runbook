#!/usr/bin/env bash
#
# Dump the PostgreSQL database to backups/runbook-YYYYMMDD.dump
# Keeps the last 14 days of dumps (override with KEEP_DAYS).
#
# Usage:  ./bin/backup-db.sh
# Cron:   0 3 * * * cd /var/www/runbook && ./bin/backup-db.sh >> /var/log/runbook-backup.log 2>&1
#
set -euo pipefail
cd "$(dirname "$0")/.."

BACKUP_DIR="backups"
KEEP_DAYS="${KEEP_DAYS:-14}"
STAMP="$(date +%Y%m%d)"
OUT="${BACKUP_DIR}/runbook-${STAMP}.dump"

if [ -f .env.local ] && grep -q '^APP_ENV=prod' .env.local 2>/dev/null; then
	COMPOSE=(docker compose --env-file .env.local -f compose.yaml -f compose.prod.yaml)
else
	COMPOSE=(docker compose)
fi

mkdir -p "$BACKUP_DIR"

echo "==> Writing backup to ${OUT}"
"${COMPOSE[@]}" exec -T database pg_dump \
	-U "${POSTGRES_USER:-app}" \
	-d "${POSTGRES_DB:-runbook}" \
	-Fc > "$OUT"

# Drop empty dumps (e.g. container not ready)
if [ ! -s "$OUT" ]; then
	echo "Backup file is empty — aborting." >&2
	rm -f "$OUT"
	exit 1
fi

echo "==> Pruning dumps older than ${KEEP_DAYS} days"
find "$BACKUP_DIR" -type f -name 'runbook-*.dump' -mtime "+${KEEP_DAYS}" -delete

echo "==> Done ($(du -h "$OUT" | cut -f1))."
