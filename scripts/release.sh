#!/usr/bin/env bash
set -euo pipefail

# Release without immutable images (spec 114 D1/B7). The deploy is a git tag
# plus bind mount; the six mitigations are composer --no-dev, a pre-deploy
# backup, migrate --force, config/route cache, queue restart and the ops gate.
#
#   TAG=v1.2.3 BACKUP_DIR=/srv/practice-backups ./scripts/release.sh
#
# Rollback: check out the previous tag, restore the pre-deploy dump, run
# `php artisan queue:restart`. It is best-effort; migrations are additive.

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "${REPO_ROOT}"

TAG="${1:-${TAG:-}}"

if [ -z "${TAG}" ]; then
  echo "Usage: TAG=v1.2.3 BACKUP_DIR=/srv/practice-backups ./scripts/release.sh" >&2
  exit 2
fi

if [ -z "${BACKUP_DIR:-}" ]; then
  echo "BACKUP_DIR is required and must point outside the repository." >&2
  exit 2
fi

if [ -n "$(git status --porcelain)" ]; then
  echo "Working tree is dirty; commit or stash before a release." >&2
  exit 2
fi

echo "==> Fetching tags and checking out ${TAG}"
git fetch --tags
git checkout "${TAG}"

echo "==> Installing production dependencies"
docker compose exec -T php composer install --no-dev --optimize-autoloader

echo "==> Backing up before migrations"
BACKUP_DIR="${BACKUP_DIR}" ./scripts/backup.sh

echo "==> Running migrations (never --seed, never fresh)"
docker compose exec -T php php artisan migrate --force

echo "==> Syncing permissions and default reference lists"
docker compose exec -T php php artisan practice:sync-permissions
docker compose exec -T php php artisan practice:seed-reference

echo "==> Caching config and routes"
docker compose exec -T php php artisan config:cache
docker compose exec -T php php artisan route:cache

echo "==> Fixing storage ownership for www-data"
docker compose exec -T php chown -R www-data:www-data storage bootstrap/cache

echo "==> Restarting web and workers"
docker compose restart php queue queue-exports queue-imports scheduler
docker compose exec -T php php artisan queue:restart

echo "==> Ops gate"
docker compose exec -T php php artisan ops:check --only=dependencies,db

HEALTH_URL="${HEALTH_URL:-http://127.0.0.1/api/v1/health}"
echo "==> HTTP health gate: ${HEALTH_URL}"
curl -fsS "${HEALTH_URL}" >/dev/null

echo "Release ${TAG} completed."
echo "Rollback: git checkout <previous-tag>; restore ${BACKUP_DIR}/<stamp>/database.sql; php artisan queue:restart."
