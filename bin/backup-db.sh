#!/usr/bin/env bash
#
# Dump the PostgreSQL database to backups/runbook-YYYYMMDD.dump
#
# Usage:  ./bin/backup-db.sh
#
set -euo pipefail
cd "$(dirname "$0")/.."

BACKUP_DIR="backups"
STAMP="$(date +%Y%m%d)"
OUT="${BACKUP_DIR}/runbook-${STAMP}.dump"

if [ -f .env.local ] && grep -q '^APP_ENV=prod' .env.local 2>/dev/null; then
	COMPOSE=(docker compose -f compose.yaml -f compose.prod.yaml)
else
	COMPOSE=(docker compose)
fi

mkdir -p "$BACKUP_DIR"

echo "==> Writing backup to ${OUT}"
"${COMPOSE[@]}" exec -T database pg_dump \
	-U "${POSTGRES_USER:-app}" \
	-d "${POSTGRES_DB:-runbook}" \
	-Fc > "$OUT"

echo "==> Done."
