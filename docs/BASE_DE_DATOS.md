# Base de Datos B40

- **Motor recomendado en producción (Hostinger)**: MariaDB 10.6+ / MySQL 8.0+ con motor `InnoDB` y codificación `utf8mb4` / `utf8mb4_unicode_ci`.
- **Zona horaria**: Todas las fechas y marcas de tiempo (`*_at`) se almacenan en **UTC** y se presentan por defecto en **America/Guayaquil**.

## Diagrama Entidad-Relación (ER)

```mermaid
erDiagram
    users ||--o| user_settings : "configura"
    users ||--o{ tournaments : "administra"
    tournaments ||--o{ tournament_rules : "versiona"
    tournaments ||--o{ teams : "inscribe"
    tournaments ||--o{ players : "registra"
    teams ||--o{ team_players : "integra"
    players ||--o{ team_players : "pertenece"
    tournaments ||--o{ tournament_members : "autoriza"
    tournaments ||--o{ tournament_invitations : "invita"
    tournaments ||--o{ tournament_stages : "estructura"
    tournament_stages ||--o{ tournament_groups : "agrupa"
    tournament_groups ||--o{ group_members : "contiene"
    tournament_stages ||--o{ tournament_rounds : "organiza"
    tournaments ||--o{ tournament_tables : "habilita"
    tournament_rounds ||--o{ matches : "programa"
    matches ||--o{ match_dependencies : "encadena"
    matches ||--o{ match_games : "compone_chicas"
    match_games ||--o{ score_events : "audita_puntos"
    matches ||--o{ match_assignments : "asigna_mesa"
    matches ||--o{ match_confirmations : "confirma"
    tournament_stages ||--o{ tournament_standings : "clasifica"
    tournaments ||--o{ tournament_snapshots : "respalda"
    tournaments ||--o{ activity_logs : "registra"
    tournaments ||--o{ incidents : "reporta"
    tournaments ||--o{ notifications : "notifica"
```

## Entidades Principales

| Tabla | Propósito | Claves / Integridad |
|---|---|---|
| `users` / `user_settings` | Cuentas de organizadores y preferencias | `email` único, soft delete |
| `tournaments` | Campeonatos independientes | `uuid`, `slug`, `access_code` únicos, `version` optimista |
| `tournament_rules` | Snapshot versionado del reglamento del 40 | Único `(tournament_id, version)` |
| `teams`, `players`, `team_players` | Parejas e integrantes sin requerir cuenta | Único `(tournament_id, code)`, `(team_id, slot)` |
| `tournament_members` / `invitations` | Roles granulares y enlaces revocables | `token_hash` y `short_code` únicos |
| `tournament_stages`, `groups`, `rounds` | Fases, grupos equilibrados y rondas | FKs en cascada controlada |
| `tournament_tables` | Mesas físicas disponibles | Único `(tournament_id, table_number)` |
| `matches` / `match_dependencies` | Enfrentamientos y DAG de avance | `version` optimista, `is_bye`, `is_locked` |
| `match_games` / `score_events` | Chicas y libro mayor inmutable de puntos | `operation_uuid` único para idempotencia |
| `tournament_standings` | Tabla oficial de posiciones | Único `(stage_id, group_id, team_id)` |
| `activity_logs` / `tournament_snapshots` | Auditoría y copias SHA-256 recuperables | Checksum `sha256` |
