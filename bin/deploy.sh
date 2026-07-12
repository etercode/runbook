#!/usr/bin/env bash
#
# Production deploy: pull latest code, rebuild containers, run migrations.
#
# Usage:  ./bin/deploy.sh
#
set -euo pipefail
cd "$(dirname "$0")/.."

if [ ! -f .env.local ]; then
	echo "Missing .env.local — create it with prod secrets before deploying." >&2
	exit 1
fi

COMPOSE=(docker compose --env-file .env.local -f compose.yaml -f compose.prod.yaml)

echo "==> Pulling latest changes"
git fetch origin main
git reset --hard origin/main

echo "==> Building and starting containers"
"${COMPOSE[@]}" up -d --build

echo "==> Waiting for the database to be healthy"
until "${COMPOSE[@]}" exec -T database pg_isready \
	-U "${POSTGRES_USER:-app}" -d "${POSTGRES_DB:-runbook}" >/dev/null 2>&1; do
	sleep 1
done

echo "==> Running database migrations"
"${COMPOSE[@]}" exec -T php php bin/console doctrine:migrations:migrate --no-interaction

echo "==> Warming the production cache"
"${COMPOSE[@]}" exec -T php php bin/console cache:clear --env=prod --no-warmup
"${COMPOSE[@]}" exec -T php php bin/console cache:warmup --env=prod

cat <<EOF

==> Deploy complete.
   API: http://localhost:8090  (put your HTTPS reverse proxy in front)
EOF
