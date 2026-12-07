# Changelog — Proyecto J40

## [1.0.0] — 2026-12-07
### Añadido
- Plataforma completa **J40** en Laravel 13 (PHP 8.3) + Blade + Tailwind CSS v4 + Alpine.js + Vite.
- Base de datos normalizada de 27 tablas compatible con MariaDB/MySQL InnoDB (`utf8mb4`) y SQLite, con timestamps UTC y visualización `America/Guayaquil`.
- Motor independiente de torneos: Eliminación directa, Todos contra todos, Sistema suizo (solver backtracking sin revanchas), Fase de grupos con clasificación normalizada y Doble eliminación con contracción topológica de DAG.
- Asistente de creación en 6 pasos, modalidad rápida con recuperación privada y Asistente de recomendación de formatos.
- Editor inteligente de llaves con bloqueo de partidas físicas en curso y reorganización segura.
- Reglamento configurable del Cuarenta ecuatoriano (40 pts, caída, limpia, caída y limpia, ronda, regla de los 30, regla del 38, cartón, zapatero, modo reglamentario y rápido).
- Marcador digital móvil con cola offline IndexedDB, idempotencia (`operation_uuid`), control optimista de versión (`409`) y deshacer/correcciones auditadas.
- Sincronización en vivo por polling adaptativo con `ETag` y caché por versión, Modo Pantalla Gigante para TV, compartir con QR e invitaciones con expiración/revocación y alcance por mesa.
- Exportaciones CSV, Excel (`.xlsx`), PDF resumen, versión imprimible y Certificados PDF de campeón/subcampeón.
- PWA instalable (`manifest.webmanifest` + `sw.js` + `/offline`).
- Panel de Superadministración global (`/admin`) y API REST versionada `/api/v1` documentada con OpenAPI 3.1.
- Suite de 43 pruebas automatizadas (1,442+ aserciones), documentación técnica en `/docs` y scripts de despliegue/respaldo para Hostinger.
