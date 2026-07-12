#!/usr/bin/env bash
#
# One-shot local setup for the Runbook backend. Brings up the containers,
# installs dependencies, creates the database schema, and seeds an admin user
# (also used by the MCP server). Safe to re-run.
#
# Usage:  ./bin/setup-dev.sh
#
set -euo pipefail
cd "$(dirname "$0")/.."

# Admin / MCP author credentials (override via env before running if you like).
ADMIN_EMAIL="${ADMIN_EMAIL:-admin@runbook.local}"
ADMIN_PASSWORD="${ADMIN_PASSWORD:-runbook123}"
ADMIN_NAME="${ADMIN_NAME:-Runbook Admin}"

echo "==> Building and starting containers"
docker compose up -d --build

echo "==> Waiting for the database to be healthy"
until docker compose exec -T database pg_isready -U app -d runbook >/dev/null 2>&1; do
	sleep 1
done

echo "==> Installing PHP dependencies"
docker compose exec -T php composer install --no-interaction

echo "==> Ensuring the uploads directory is writable by the container"
mkdir -p public/uploads
chmod 777 public/uploads

echo "==> Creating the database schema"
# Generate an initial migration from the entities, then run it. If a migration
# already exists this is a no-op diff; migrate is always safe to re-run.
docker compose exec -T php php bin/console doctrine:database:create --if-not-exists --no-interaction
if ! ls migrations/Version*.php >/dev/null 2>&1; then
	docker compose exec -T php php bin/console make:migration --no-interaction || true
fi
docker compose exec -T php php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

echo "==> Seeding the admin / MCP author user ($ADMIN_EMAIL)"
docker compose exec -T php php bin/console app:user:create \
	"$ADMIN_EMAIL" "$ADMIN_PASSWORD" --name "$ADMIN_NAME" --admin || \
	echo "    (user already exists — skipping)"

cat <<EOF

==> Done.
   API:        http://localhost:8090
   API docs:   http://localhost:8090/docs
   Admin user: $ADMIN_EMAIL / $ADMIN_PASSWORD  (change it!)

   Make sure MCP_AUTHOR_EMAIL in .env(.local) matches the admin email above,
   then wire the MCP server into your client (see README.md).
EOF
