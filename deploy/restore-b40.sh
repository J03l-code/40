#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="${1:-}"
if [ -z "${BACKUP_DIR}" ] || [ ! -d "${BACKUP_DIR}" ]; then
  echo "Uso: bash deploy/restore-b40.sh /ruta/al/respaldo/b40-YYYYMMDD-HHMMSS"
  exit 1
fi

if [ ! -f ".env" ]; then
  echo "ERROR: Ejecuta desde la raíz del proyecto B40."
  exit 1
fi

set -a
source .env
set +a

if [ -f "${BACKUP_DIR}/database.sql.gz" ]; then
  sha256sum -c "${BACKUP_DIR}/database.sql.gz.sha256"
  gunzip -c "${BACKUP_DIR}/database.sql.gz" | mysql -h "${DB_HOST}" -P "${DB_PORT:-3306}" -u "${DB_USERNAME}" -p"${DB_PASSWORD}" "${DB_DATABASE}"
elif [ -f "${BACKUP_DIR}/database.sqlite.gz" ]; then
  sha256sum -c "${BACKUP_DIR}/database.sqlite.gz.sha256"
  gunzip -c "${BACKUP_DIR}/database.sqlite.gz" > database/database.sqlite
fi

if [ -f "${BACKUP_DIR}/storage-public.tar.gz" ]; then
  sha256sum -c "${BACKUP_DIR}/storage-public.tar.gz.sha256"
  tar -xzf "${BACKUP_DIR}/storage-public.tar.gz" -C storage/app
fi

php artisan optimize:clear
echo "Restauración completada y verificada desde ${BACKUP_DIR}"
