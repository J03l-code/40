# Seguridad y Privacidad J40

## Controles Implementados (OWASP)
1. **Inyección SQL**: Todas las consultas utilizan Eloquent ORM o parámetros enlazados (`?`).
2. **XSS**: Plantillas Blade con escape automático (`{{ ... }}`) y validación estricta de entradas en backend.
3. **CSRF**: Protección activa mediante tokens CSRF en formularios web (`VerifyCsrfToken`).
4. **IDOR (Acceso Directo Inseguro a Objetos)**:
   - `TournamentPermissionService` verifica pertenencia explícita (`$match->tournament_id === $tournament->id`) y rol en cada operación.
   - Los códigos públicos de torneo (`access_code`) solo otorgan lectura; nunca escritura.
5. **Fuerza bruta y abuso**: Rate limiting configurado (`login` 5/min, `join` 15/min, `scoring` 120/min, `api` 180/min).
6. **Concurrencia y manipulación de resultados**: Bloqueo pesimista (`lockForUpdate`), control optimista de versión (`version`), idempotencia (`operation_uuid` único) y libro mayor inmutable (`score_events` + `activity_logs`).
7. **Cabeceras HTTP**: `SecurityHeadersMiddleware` inyecta `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy` y `Strict-Transport-Security` en HTTPS producción.
8. **Sesiones y contraseñas**: Hash bcrypt (`BCRYPT_ROUNDS=12`), regeneración de ID de sesión al autenticar, gestión y revocación de sesiones activas en `/perfil`.
9. **Secretos**: `.env` fuera del repositorio Git; nunca se publican contraseñas administrativas predeterminadas.
10. **Privacidad (LOPDP Ecuador)**: No se solicita cédula, dirección, nacimiento ni teléfono. Correos ocultos en vistas públicas. Exportación JSON y eliminación de cuenta disponibles en `/perfil`.
