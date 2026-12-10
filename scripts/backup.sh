#!/usr/bin/env bash
set -euo pipefail

# Backup the MySQL database and private files from the Compose stack.
# Does not modify application data. Store BACKUP_DIR outside the deployment
# volume in production and test restores regularly.

BACKUP_DIR="${BACKUP_DIR:-./backups}"
STAMP="$(date +%Y%m%d-%H%M%S)"
TARGET="${BACKUP_DIR}/${STAMP}"

mkdir -p "${TARGET}"

docker compose exec -T mysql sh -c \
  'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --quick "${MYSQL_DATABASE:-practice}"' \
  > "${TARGET}/database.sql"

if [ -d src/storage/app/private ]; then
  tar -czf "${TARGET}/private-files.tgz" -C src storage/app/private
fi

du -sh "${TARGET}"
echo "Backup written to ${TARGET}"
