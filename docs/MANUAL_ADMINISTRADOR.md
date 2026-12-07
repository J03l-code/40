# Manual del Administrador y Superadministrador J40

## 1. Creación de cuenta Superadministrador en Producción
Por seguridad, no existen contraseñas predeterminadas. Tras desplegar en Hostinger, crea o promueve tu cuenta desde SSH:
```bash
php artisan tinker --execute "App\Models\User::where('email','tu@correo.com')->update(['is_superadmin' => true]);"
```

## 2. Funciones del Panel `/admin`
- **Métricas globales**: Usuarios registrados/activos, torneos por estado, parejas, partidas completadas e incidencias abiertas.
- **Moderación de usuarios**: Suspender o reactivar cuentas (`is_suspended`), revocando inmediatamente sus sesiones.
- **Incidencias**: Revisar reportes de disputas de marcador, dudas reglamentarias o fallos técnicos y marcar resolución.
- **Configuración global (`app_settings`)**: Editar nombre comercial (`J40`), eslogan, límite máximo de parejas por torneo y activar/desactivar el **Modo Mantenimiento**.
- **Auditoría de seguridad**: Revisar inicios de sesión fallidos, cambios de permisos y correcciones críticas.
