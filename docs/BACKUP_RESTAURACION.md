# Procedimiento de Copias de Seguridad y Restauración J40

## Qué se respalda
1. **Base de datos MariaDB/MySQL** (`mysqldump --single-transaction --routines --triggers`).
2. **Archivos de usuario** (`storage/app/public/`).
3. **Configuración crítica** (`.env` cifrado/resguardado fuera de `public_html`).
4. **Código versionado** (etiquetas/commits en GitHub).

## Respaldo Manual
Ejecuta desde la raíz privada de la aplicación (`b40-app`):
```bash
bash deploy/backup-b40.sh /home/TU_USUARIO/b40-backups
```
Los archivos se guardan comprimidos con verificación SHA-256 **fuera de `public_html`**.

## Automatización en Hostinger (Cron Job)
En hPanel -> **Avanzado -> Cron Jobs**, programa un cron diario (ej. 03:00 AM):
```bash
/bin/bash /home/TU_USUARIO/b40-app/deploy/backup-b40.sh /home/TU_USUARIO/b40-backups >> /home/TU_USUARIO/b40-backups/cron.log 2>&1
```

## Restauración y Verificación de Integridad
```bash
bash deploy/restore-b40.sh /home/TU_USUARIO/b40-backups/b40-YYYYMMDD-HHMMSS
```
El script verifica los checksums `.sha256` antes de importar el volcado SQL y restaurar `storage/app/public`.
> **Importante**: Prueba periódicamente la restauración en una base de datos de staging antes de confiar en cualquier respaldo.

## Reversión de Versión de Código (Rollback)
```bash
git fetch origin
git checkout <commit-o-tag-anterior>
composer install --no-dev --optimize-autoloader
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
```
