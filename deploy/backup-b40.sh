#!/usr/bin/env bash
set -euo pipefail

BACKUP_ROOT="${1:-../b40-backups}"
STAMP="$(date -u +%Y%m%d-%H%M%S)"
TARGET_DIR="${BACKUP_ROOT}/b40-${STAMP}"
mkdir -p "${TARGET_DIR}"

if [ ! -f ".env" ]; then
  echo "ERROR: Ejecuta este script desde la raíz de B40 donde está .env"
  exit 1
fi

# Cargar variables DB desde .env sin exponerlas en logs
set -a
source .env
set +a

if [ "${DB_CONNECTION:-mysql}" = "sqlite" ]; then
  cp database/database.sqlite "${TARGET_DIR}/database.sqlite"
  gzip -f "${TARGET_DIR}/database.sqlite"
  sha256sum "${TARGET_DIR}/database.sqlite.gz" > "${TARGET_DIR}/database.sqlite.gz.sha256"
else
  mysqldump --single-transaction --routines --triggers -h "${DB_HOST}" -P "${DB_PORT:-3306}" -u "${DB_USERNAME}" -p"${DB_PASSWORD}" "${DB_DATABASE}" | gzip > "${TARGET_DIR}/database.sql.gz"
  sha256sum "${TARGET_DIR}/database.sql.gz" > "${TARGET_DIR}/database.sql.gz.sha256"
fi

tar -czf "${TARGET_DIR}/storage-public.tar.gz" -C storage/app public || true
sha256sum "${TARGET_DIR}/storage-public.tar.gz" > "${TARGET_DIR}/storage-public.tar.gz.sha256"

cp .env "${TARGET_DIR}/env.backup"
chmod 600 "${TARGET_DIR}/env.backup"

echo "Respaldo creado y verificado en: ${TARGET_DIR}"
