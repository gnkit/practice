#!/usr/bin/env bash
set -euo pipefail
umask 077

# Dump MySQL and the private files into a directory outside the repository.
# The target must stay off the deployment volume, otherwise a host loss takes
# the backups with it. Restores are rehearsed with scripts/restore-drill.sh.

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [ -z "${BACKUP_DIR:-}" ]; then
  echo "BACKUP_DIR is required and must point outside the repository." >&2
  echo "Example: BACKUP_DIR=/srv/practice-backups ./scripts/backup.sh" >&2
  exit 2
fi

mkdir -p "${BACKUP_DIR}"
BACKUP_DIR="$(cd "${BACKUP_DIR}" && pwd)"

case "${BACKUP_DIR}/" in
  "${REPO_ROOT}"/*)
    echo "BACKUP_DIR must be outside the repository: ${BACKUP_DIR}" >&2
    exit 2
    ;;
esac

STAMP="$(date +%Y%m%d-%H%M%S)"
TARGET="${BACKUP_DIR}/${STAMP}"
mkdir -p "${TARGET}"

DB_NAME="$(docker compose exec -T mysql sh -c 'printf %s "$MYSQL_DATABASE"')"

if [ -z "${DB_NAME}" ]; then
  echo "MYSQL_DATABASE is empty in the mysql container." >&2
  exit 2
fi

echo "Dumping ${DB_NAME} ..."
docker compose exec -T mysql sh -c \
  'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" \
    --single-transaction --quick --routines --triggers --events --hex-blob \
    --default-character-set=utf8mb4 "$MYSQL_DATABASE"' \
  > "${TARGET}/database.sql"

ARTIFACTS=("database.sql")

if docker compose exec -T php test -d /var/www/storage/app/private; then
  docker compose exec -T php tar -czf - -C /var/www storage/app/private \
    > "${TARGET}/private-files.tgz"
  ARTIFACTS+=("private-files.tgz")
fi

ENCRYPTION="none"

if [ -n "${BACKUP_ENCRYPTION_RECIPIENT:-}" ]; then
  if ! command -v gpg >/dev/null 2>&1; then
    echo "BACKUP_ENCRYPTION_RECIPIENT is set but gpg is not installed." >&2
    exit 2
  fi

  for artifact in "${ARTIFACTS[@]}"; do
    gpg --batch --yes --quiet --encrypt \
      --recipient "${BACKUP_ENCRYPTION_RECIPIENT}" \
      --output "${TARGET}/${artifact}.gpg" "${TARGET}/${artifact}"
    rm -f "${TARGET}/${artifact}"
  done

  ENCRYPTION="gpg:${BACKUP_ENCRYPTION_RECIPIENT}"
  ARTIFACTS=("database.sql.gpg")

  if [ -f "${TARGET}/private-files.tgz.gpg" ]; then
    ARTIFACTS+=("private-files.tgz.gpg")
  fi
fi

{
  echo "created_at=$(date -Is)"
  echo "database=${DB_NAME}"
  echo "git_commit=$(git -C "${REPO_ROOT}" rev-parse --short HEAD 2>/dev/null || echo unknown)"
  echo "encryption=${ENCRYPTION}"
  echo "files:"
} > "${TARGET}/manifest.txt"

for artifact in "${ARTIFACTS[@]}"; do
  (cd "${TARGET}" && sha256sum "${artifact}") >> "${TARGET}/manifest.txt"
done

chmod 600 "${TARGET}"/*
du -sh "${TARGET}"
echo "Backup written to ${TARGET}"
