# Limitaciones y Alcance Conocido

1. **Sin WebSockets nativos en Hosting Compartido**: Hostinger Web/Cloud estándar no soporta demonios Node/WebSocket permanentes sin VPS. J40 utiliza polling adaptativo optimizado con `ETag` (`304 Not Modified`) y caché por versión (`2s` en marcador activo, `3.5s` en vivo, `4s` en pantalla gigante, pausado al ocultar pestaña).
2. **Validación en navegadores externos**: Las pruebas automatizadas ejecutadas en este entorno cubrieron el motor PHP, base de datos SQLite en memoria y local, API HTTP y compilación Vite. La inspección visual interactiva en **Safari de iPhone, Firefox, Chrome y Edge físicos** debe validarse manualmente o en staging antes de abrir a producción masiva.
3. **Pruebas de carga**: El benchmark local se ejecutó sobre `php -S` (servidor CLI monoproceso de PHP en Windows). Las métricas reales de 100–200 usuarios simultáneos bajo LiteSpeed/MariaDB deben validarse en el entorno de staging de Hostinger.
4. **Notificaciones Web Push**: La arquitectura contempla tabla `notifications` e interacción sonora opcional; el envío Push fuera del navegador (VAPID/FCM) queda preparado para una versión posterior.
5. **Aviso legal**: Los textos de Privacidad (`/privacidad`) y Términos (`/terminos`) están redactados como base alineada con minimización de datos (LOPDP Ecuador) y deben ser revisados por asesoría legal antes de uso comercial.
