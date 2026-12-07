# Guía de Despliegue en Hostinger (Web / Cloud Hosting)

## 1. Requisitos del Servidor Hostinger
- **PHP**: 8.3 o superior (`bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip`).
- **Base de datos**: MariaDB / MySQL (InnoDB, `utf8mb4_unicode_ci`).
- **Servidor web**: Apache o LiteSpeed (compatible con `public/.htaccess`).
- **No requiere**: Docker, Redis, Node.js en producción ni servidores WebSocket dedicados. Los assets frontend compilados se encuentran ya incluidos en `public/build/`.

## 2. Separación del Código Privado y `public_html`
Mantén el código fuente privado de Laravel **fuera** del directorio accesible públicamente (`public_html`):

```text
/home/TU_USUARIO/
├── b40-app/                 <-- Repositorio completo (privado, fuera de public_html)
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   ├── public/
│   ├── resources/
│   ├── storage/
│   ├── .env                 <-- Credenciales reales (NUNCA dentro de public_html)
│   └── vendor/
└── domains/TU-DOMINIO/
    └── public_html/         <-- Apunta al contenido de b40-app/public (symlink o document root)
```

> [!IMPORTANT]
> Nunca subas `.env`, `storage/`, `vendor/` o `database/` directamente dentro de `public_html`. Configura el **Document Root** de Hostinger (en hPanel o mediante symlink `ln -s /home/TU_USUARIO/b40-app/public /home/TU_USUARIO/domains/TU-DOMINIO/public_html`) para exponer únicamente `public/`.

## 3. Pasos de Despliegue Inicial (Staging primero)
1. Prueba primero en un **subdominio de staging** (ej. `staging.tu-dominio.com`) antes de pasar al dominio principal.
2. En hPanel -> **Bases de Datos MySQL**: crea la base de datos y un usuario con permisos únicamente sobre esa base de datos (sin privilegios globales innecesarios).
3. Clona el repositorio vía SSH o Git de Hostinger en `/home/TU_USUARIO/b40-app`.
4. Copia `.env.production.example` a `.env` y completa los valores reales de Hostinger (`APP_URL`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `MAIL_*`).
5. Ejecuta el script de despliegue (`bash deploy/hostinger-deploy.sh`) o manualmente:
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan key:generate --force   # SOLO en la primera instalación
   php artisan migrate --force
   php artisan db:seed --class=AppSettingsSeeder --force
   php artisan storage:link
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
6. Verifica permisos de escritura:
   ```bash
   chmod -R 775 storage bootstrap/cache
   ```
7. Activa el certificado **SSL / HTTPS** en hPanel y verifica que `APP_URL=https://tu-dominio.com` fuerce HTTPS.
8. Configura el cron de Laravel en hPanel (cada minuto si usas tareas programadas) y un cron diario de respaldo (`deploy/backup-b40.sh`).

## 4. Checklist Pre-Producción
- [ ] `APP_ENV=production` y `APP_DEBUG=false` en `.env`.
- [ ] Nunca ejecutar `migrate:fresh` ni `db:wipe` en producción.
- [ ] Confirmar que `https://tu-dominio.com/.env` responde `403` o `404` (nunca legible).
- [ ] Confirmar `https://tu-dominio.com/up` responde HTTP `200`.
- [ ] Verificar respaldo inicial recuperable antes de abrir al público.
