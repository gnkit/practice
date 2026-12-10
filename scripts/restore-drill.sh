#!/usr/bin/env bash
set -euo pipefail

# Restore the latest (or a given) backup into a throwaway database, verify the
# schema and a smoke count, then drop it. This never writes to the live
# database. Run monthly and record the elapsed time as the restore RTO.

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_PATH="${1:-}"

if [ -z "${BACKUP_PATH}" ]; then
  if [ -z "${BACKUP_DIR:-}" ]; then
    echo "Usage: ./scripts/restore-drill.sh /path/to/backup [or set BACKUP_DIR]" >&2
    exit 2
  fi

  BACKUP_PATH="$(find "${BACKUP_DIR}" -mindepth 1 -maxdepth 1 -type d -name '20*' | sort | tail -n 1)"
fi

if [ -z "${BACKUP_PATH}" ] || [ ! -d "${BACKUP_PATH}" ]; then
  echo "Backup directory not found: ${BACKUP_PATH:-<empty>}" >&2
  exit 2
fi

if [ -f "${BACKUP_PATH}/database.sql.gpg" ]; then
  DUMP="${BACKUP_PATH}/database.sql.gpg"
elif [ -f "${BACKUP_PATH}/database.sql" ]; then
  DUMP="${BACKUP_PATH}/database.sql"
else
  echo "No database.sql or database.sql.gpg in ${BACKUP_PATH}" >&2
  exit 2
fi

RESTORE_DB="practice_restore_$(date +%Y%m%d%H%M%S)"
START="$(date +%s)"
CONFIG_CACHE="${REPO_ROOT}/src/bootstrap/cache/config.php"
CONFIG_WAS_CACHED=0

cleanup() {
  docker compose exec -T mysql sh -c \
    'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "DROP DATABASE IF EXISTS \`'"${RESTORE_DB}"'\`;"' \
    >/dev/null 2>&1 || true

  if [ "${CONFIG_WAS_CACHED}" = "1" ]; then
    docker compose exec -T php php artisan config:cache >/dev/null 2>&1 || true
  fi
}
trap cleanup EXIT

echo "Restoring ${DUMP} into ${RESTORE_DB} ..."

docker compose exec -T mysql sh -c \
  'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD" \
    -e "CREATE DATABASE \`'"${RESTORE_DB}"'\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
        GRANT ALL ON \`'"${RESTORE_DB}"'\`.* TO \"$MYSQL_USER\"@\"%\";"'

if [ "${DUMP##*.}" = "gpg" ]; then
  gpg --batch --quiet --decrypt "${DUMP}" | \
    docker compose exec -T mysql sh -c \
      'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD" '"${RESTORE_DB}"
else
  docker compose exec -T mysql sh -c \
    'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD" '"${RESTORE_DB}" < "${DUMP}"
fi

# `DB_DATABASE` overrides the container environment, but a cached config
# ignores it. Clear the cache for the drill and restore it on exit.
if [ -f "${CONFIG_CACHE}" ]; then
  CONFIG_WAS_CACHED=1
  docker compose exec -T php php artisan config:clear >/dev/null
fi

echo "Checking migrations ..."
docker compose exec -T -e "DB_DATABASE=${RESTORE_DB}" php \
  php artisan migrate:status --no-interaction

echo "Smoke query ..."
docker compose exec -T mysql sh -c \
  'exec mysql -N -uroot -p"$MYSQL_ROOT_PASSWORD" '"${RESTORE_DB}"' \
    -e "SELECT CONCAT(\"migrations=\", COUNT(*)) FROM migrations;"'

ELAPSED="$(( $(date +%s) - START ))"
echo "Restore drill passed in ${ELAPSED}s (target RTO: 60 min)."
