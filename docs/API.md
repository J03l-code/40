# Documentación de API v1 (`B40`)

Todos los endpoints viven bajo `/api/v1`, responden JSON estructurado y aplican rate limiting (`throttle:api` = 180 req/min; `throttle:scoring` = 120 req/min) más autorización estricta por torneo (`TournamentPermissionService`).

Ver especificación formal OpenAPI 3.1 en [openapi.yaml](./openapi.yaml).

## Resumen de Endpoints

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/api/v1/health` | Estado del servicio |
| `POST` | `/api/v1/tournaments` | Crear torneo (autenticado o rápido) |
| `GET` | `/api/v1/tournaments/{tournament}` | Consultar torneo y reglamento |
| `PATCH` | `/api/v1/tournaments/{tournament}` | Editar metadatos del torneo |
| `POST` | `/api/v1/tournaments/{tournament}/teams` | Registrar una pareja |
| `POST` | `/api/v1/tournaments/{tournament}/teams/import` | Importación masiva texto/CSV |
| `POST` | `/api/v1/tournaments/{tournament}/brackets/preview` | Vista previa del cuadro |
| `POST` | `/api/v1/tournaments/{tournament}/brackets/confirm` | Confirmar y persistir cuadro |
| `POST` | `/api/v1/tournaments/{tournament}/brackets/reorganize` | Bloquear partidas y reorganizar |
| `POST` | `/api/v1/tournaments/{tournament}/start` | Iniciar campeonato oficial |
| `GET` | `/api/v1/tournaments/{tournament}/matches` | Listar enfrentamientos paginados |
| `POST` | `/api/v1/tournaments/{tournament}/matches/{match}/start` | Asignar mesa e iniciar partida |
| `POST` | `/api/v1/tournaments/{tournament}/matches/{match}/score` | Registrar jugada (`operation_uuid` idempotente + `expected_version`) |
| `POST` | `/api/v1/tournaments/{tournament}/matches/{match}/correct` | Corrección administrativa auditada |
| `POST` | `/api/v1/tournaments/{tournament}/matches/{match}/confirm` | Confirmar resultado pendiente |
| `GET` | `/api/v1/tournaments/{tournament}/standings` | Consultar tabla de posiciones |
| `POST` | `/api/v1/tournaments/{tournament}/tables/assign` | Asignar mesa manualmente |
| `GET` | `/api/v1/tournaments/{tournament}/updates` | Polling adaptativo con `ETag` (`304` si sin cambios) |
| `POST` | `/api/v1/tournaments/{tournament}/finish` | Evaluar cierre y campeón |
| `GET` | `/api/v1/tournaments/{tournament}/export` | Descargar `csv`, `xlsx` o `pdf` |
