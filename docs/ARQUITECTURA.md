# Arquitectura del Sistema J40

## 1. Visión General

J40 es una aplicación web monolítica modular construida sobre **Laravel 13 (PHP 8.3)** y **MariaDB/MySQL (InnoDB, utf8mb4)**, diseñada específicamente para funcionar en alojamiento **Hostinger Web / Cloud** sin requerir Docker, Redis, procesos Node.js permanentes ni servidores WebSocket dedicados.

```mermaid
flowchart TD
    U["Navegador / Móvil / PWA / Pantalla Gigante"] -->|"HTTPS + Polling Adaptativo (ETag/version)"| H["Apache / LiteSpeed (Hostinger)"]
    H -->|"public/index.php"| R["Laravel Router (Web + API v1)"]
    R --> MW["SecurityHeaders + Maintenance + Auth/Permissions"]
    MW --> C["Controllers (Web & Api/V1)"]
    C --> S["Servicios de Dominio Desacoplados"]
    S -->|"Motor Torneos"| E["Single / Double / RoundRobin / Swiss / Groups"]
    S -->|"Marcador y Reglas"| SC["ScoringService + MatchResultService"]
    S -->|"Clasificación"| ST["StandingsService + TieBreakerService"]
    S -->|"Seguridad y Respaldos"| AU["AuditService + TournamentRecoveryService"]
    S --> DB[("MariaDB / MySQL InnoDB (UTC)")]
    U -.->|"Sin conexión: cola auxiliar"| IDB[("IndexedDB (operation_uuid)")]
```

## 2. Capas y Servicios

- **Presentación (`resources/views`)**: Blade + Tailwind CSS v4 + Alpine.js compilados con Vite (`public/build`).
- **Controladores (`app/Http/Controllers`)**: Delgados; validan entrada, autorizan mediante `TournamentPermissionService` y delegan en servicios.
- **Motor de Torneos (`app/Services/Tournament`)**: Totalmente independiente de HTTP y vistas. Usa DTOs inmutables (`BracketPlan`, `PlannedMatch`, `PlannedDependency`) antes de persistir transaccionalmente.
- **Sincronización en vivo**: Polling adaptativo (`b40CreatePoller`) con `version` en `tournaments` y `matches` + cabeceras `ETag` (`304 Not Modified`). Arquitectura lista para añadir Laravel Echo/WebSockets en el futuro sustituyendo únicamente el transport en `resources/js/app.js`.
- **Resiliencia móvil**: Cola auxiliar en IndexedDB con `operation_uuid` único por jugada e idempotencia estricta en `score_events`.
