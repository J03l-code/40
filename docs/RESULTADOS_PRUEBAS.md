# Resultados de Pruebas Ejecutadas — B40

Fecha de ejecución: 2026-12-07
Entorno: Windows 11, PHP 8.3.32, SQLite en memoria (`:memory:`) para pruebas automatizadas, Laravel 13.45.0, Vite 8.4.1.

## 1. Suite Automatizada PHPUnit (`php artisan test --compact`)
- **Total de pruebas**: 43 pruebas
- **Aprobadas**: 43 (100%)
- **Fallidas**: 0
- **Aserciones verificadas**: 1,442
- **Duración total**: 4.66 s

### Desglose por módulo
1. `Tests\Unit\TournamentEngineMathTest` (31 pruebas, 1,322 aserciones):
   - Eliminación directa parametrizada (`2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 15, 16, 17, 23, 31, 32, 33, 50, 63, 64, 65, 100, 128, 256` parejas): $N-1$ partidos efectivos, $B-N$ BYEs, cero auto-cruces, cero cruces vacío vs vacío, semilla reproducible y grafo acíclico.
   - Casos específicos obligatorios (`3, 5, 6, 7, 8, 9, 12` parejas).
   - Round Robin (`4, 5, 7, 8, 12` parejas): $N(N-1)/2$ enfrentamientos sin repeticiones.
   - Doble Eliminación (`3..23` parejas no potencias de 2): $2(N-1)$ partidos base y grafo acíclico.
   - Fase de grupos (`6..23` parejas): diferencia máxima de tamaño $\le 1$.
   - Sistema suizo (`7` parejas, 4 rondas): solver backtracking sin revanchas y rotación justa de descansos.
2. `Tests\Feature\CuarentaScoringRulesTest` (2 pruebas):
   - Regla de los 30 (bloqueo de ronda), Regla del 38 (solo caída cierra), desbordamiento desde 36, Cartón, Zapatero, Mejor de 3 chicas, Deshacer última jugada, Idempotencia (`operation_uuid`) y Conflicto optimista (`409`).
3. `Tests\Feature\GranTorneoAcceptanceTest` (1 prueba integral de 30 pasos):
   - Registro, inicio, creación de "Gran Torneo de Cuarenta" (7 parejas, 2 mesas, 2 barajas), bloqueo de 2 partidas iniciadas en Mesa 1 y Mesa 2 + reorganización del resto, 2 jueces anotando simultáneamente con alcance por mesa, `ETag 304`, avance automático hasta campeón, descargas CSV/XLSX/PDF/Certificado, cierre y recuperación de sesión, torneo independiente de 12 parejas, protección anti-IDOR, corrección controlada y restauración de instantánea SHA-256.
4. `Tests\Feature\AllFormatsIntegrationTest` (1 prueba):
   - Ejecución completa hasta campeón para Todos contra todos, Suizo, Grupos + Eliminatoria y Doble Eliminación con reinicio de Gran Final.
5. `Tests\Feature\SecurityAndAuthTest` (2 pruebas):
   - Protección superadministrador (`403`), suspensión de cuentas, torneos privados y recuperación/vinculación de torneo rápido.
6. `Tests\Feature\WebUiAndApiV1Test` (4 pruebas) y `Tests\Feature\ExampleTest` (1 prueba):
   - Renderizado completo de vistas Web (Landing, Wizard 6 pasos, Llaves, En Vivo, Pantalla Gigante, Estadísticas, Compartir, Auditoría, Marcador, Perfil, Impresión) y ciclo completo API `/api/v1`.
   - Límite físico de barajas en `MatchScheduler` y desempate triple en `TieBreakerService`.

## 2. Compilación Frontend (`npm run build`)
- **Estado**: Exitoso en 392 ms (`public/build/manifest.json`, CSS 13.94 kB gzip, JS 20.24 kB gzip).

## 3. Formato de Código (`php vendor/bin/pint`)
- **Estado**: `passed` (sin errores de estilo).

## 4. Prueba de Concurrencia Local (Servidor CLI monoproceso PHP en Windows)
Endpoint medido: `GET /api/v1/tournaments/torneo-demostrativo-fiestas-de-quito/updates` (timeout por solicitud: 10 s, servidor local `php artisan serve` de 1 solo trabajador sin OPcache):
- **10 simultáneos**: 0 errores (0.0%), promedio 1,416 ms, p95 2,518 ms.
- **25 simultáneos**: 0 errores (0.0%), promedio 3,463 ms, p95 6,493 ms.
- **50 simultáneos**: 14 timeouts a 10 s (28.0% error por cola monoproceso CLI), promedio 6,658 ms.
- **100 simultáneos**: 70 timeouts a 10 s (70.0% error por cola monoproceso CLI), promedio 8,420 ms.

> **Nota técnica**: El servidor CLI de desarrollo de PHP en Windows atiende una petición a la vez (~250 ms de arranque de Laravel sin OPcache). La prueba de concurrencia real para 50–200 usuarios simultáneos debe ejecutarse en el entorno staging de Hostinger bajo **LiteSpeed/LSAPI + OPcache + MariaDB**, donde múltiples workers PHP atienden peticiones en paralelo.

## 5. Pruebas Pendientes en Entorno Destino
- Inspección visual manual/E2E en navegadores físicos (Chrome, Edge, Firefox y Safari de iPhone) en resoluciones `320px` a `1920px`.
- Prueba de carga en staging de Hostinger y verificación de restauración `mysqldump` en MariaDB real.
