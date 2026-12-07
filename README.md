# B40 — Plataforma Profesional de Torneos del Cuarenta Ecuatoriano

**El Cuarenta ecuatoriano, llevado al siguiente nivel.**

B40 es una aplicación web completa, persistente en base de datos y preparada para producción en Hostinger, diseñada para organizar, administrar y proyectar campeonatos presenciales de Cuarenta en Ecuador.

## Características Principales
- **Motor Matemático de Torneos**: Eliminación directa, Todos contra todos, Sistema suizo con solver sin revanchas, Fase de grupos con desempate normalizado y Doble eliminación real (probado de 2 a 256 parejas).
- **Edición Inteligente con Partidas en Curso**: Bloquea mesas ya iniciadas físicamente y reorganiza automáticamente al resto sin destruir el cuadro.
- **Marcador Digital Reglamentario**: Reglas configurables del Cuarenta ecuatoriano (caída, limpia, caída y limpia, ronda, regla de los 30, regla del 38, cartón, zapatero), cola auxiliar IndexedDB ante caídas de red, idempotencia y control de concurrencia.
- **Control de Mesas y Barajas**: Nunca asigna más partidos simultáneos que las barajas o mesas disponibles ni duplica parejas activas.
- **En Vivo, Pantalla Gigante y PWA**: Polling adaptativo con `ETag`, vista TV/proyector sin sesión administrativa, QR de lectura o invitación por roles y exportaciones a CSV, Excel (`.xlsx`), PDF y certificados.

## Instalación Local
```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed --class=AppSettingsSeeder
npm install && npm run build
php artisan serve
```

## Pruebas Automatizadas
```bash
php artisan test
```

## Documentación Completa (`/docs`)
- [Arquitectura](./docs/ARQUITECTURA.md)
- [Base de Datos y Diagrama ER](./docs/BASE_DE_DATOS.md)
- [Motor de Torneos](./docs/MOTOR_TORNEOS.md)
- [Reglamento del Cuarenta](./docs/REGLAMENTO_CUARENTA.md)
- [API v1](./docs/API.md) y [OpenAPI 3.1](./docs/openapi.yaml)
- [Seguridad y Privacidad](./docs/SEGURIDAD.md)
- [Despliegue en Hostinger](./docs/DESPLIEUE_HOSTINGER.md)
- [Copias de Seguridad y Restauración](./docs/BACKUP_RESTAURACION.md)
- [Manual de Usuario](./docs/MANUAL_USUARIO.md), [Manual de Anotador](./docs/MANUAL_ANOTADOR.md), [Manual de Administrador](./docs/MANUAL_ADMINISTRADOR.md)
- [Plan de Pruebas](./docs/PLAN_DE_PRUEBAS.md), [Resultados de Pruebas](./docs/RESULTADOS_PRUEBAS.md) y [Limitaciones](./docs/LIMITACIONES.md)
