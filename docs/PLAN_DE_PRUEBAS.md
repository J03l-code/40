# Plan de Pruebas B40

## Categorías Cubiertas
1. **Pruebas Matemáticas del Motor (`tests/Unit/TournamentEngineMathTest.php`)**:
   - Eliminación directa parametrizada sobre `2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 15, 16, 17, 23, 31, 32, 33, 50, 63, 64, 65, 100, 128, 256` parejas.
   - Verificación de `N - 1` partidos efectivos, `B - N` BYEs, cero auto-enfrentamientos, cero cruces vacío vs vacío, semilla reproducible y grafo acíclico.
   - Round Robin (`4, 5, 7, 8, 12`), Doble Eliminación (`3..23`), Grupos (`6..23`) y Solver Suizo con backtracking.
2. **Pruebas de Reglamento del Cuarenta y Concurrencia (`tests/Feature/CuarentaScoringRulesTest.php`)**:
   - Regla del 30, Regla del 38, desbordamiento desde 36, Cartón, Zapatero, Mejor de 3 chicas, Deshacer, Idempotencia (`operation_uuid`) y Conflicto optimista (`409`).
3. **Escenario Integral de 30 Pasos (`tests/Feature/GranTorneoAcceptanceTest.php`)**:
   - Gran Torneo de Cuarenta (7 parejas, 2 mesas, 2 barajas), bloqueo de 2 mesas iniciadas y reorganización del resto, anotación simultánea de 2 jueces con permisos por mesa, polling con `ETag 304`, avance hasta campeón, descargas CSV/XLSX/PDF/Certificado, cierre/reapertura de sesión, torneo independiente de 12 parejas con verificación anti-IDOR, corrección controlada y restauración de respaldo SHA-256.
4. **Integración de Todos los Formatos (`tests/Feature/AllFormatsIntegrationTest.php`)**:
   - Flujo completo hasta campeón para Round Robin, Suizo (3 rondas dinámicas), Grupos + Eliminatoria y Doble Eliminación con reinicio de Gran Final.
5. **Seguridad, Web UI y API v1 (`tests/Feature/SecurityAndAuthTest.php`, `tests/Feature/WebUiAndApiV1Test.php`)**:
   - Rutas públicas/autenticadas/superadmin, suspensión de cuentas, torneos privados, modalidad rápida + vinculación, límite físico de barajas y desempates triples.
6. **Pruebas de Concurrencia HTTP**:
   - Benchmark progresivo con 10, 25, 50 y 100 solicitudes concurrentes contra `/api/v1/tournaments/{slug}/updates`.
