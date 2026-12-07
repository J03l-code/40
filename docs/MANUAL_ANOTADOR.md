# Manual del Juez / Anotador de Mesa J40

## 1. Acceso al marcador
- Abre el enlace o escanea el código QR enviado por el organizador (o ingresa el código `INV-...` en `/unirse`).
- Si tienes mesas asignadas específicamente, solo podrás anotar en las partidas correspondientes a tu mesa.

## 2. Uso del Marcador Digital (`/partidas/{match}/anotar`)
- **Modo Reglamentario (predeterminado)**:
  - **Caída (+2)**, **Limpia (+2)**, **Caída y limpia (+4)**.
  - **Ronda (+2 / +4)**: Se bloquea automáticamente al llegar a 30 puntos (Regla de los 30).
  - **Regla del 38**: Cuando una pareja tiene 38 puntos, solo el botón **Caída** o **Caída y limpia** permanece habilitado para cerrar la chica en 40.
  - **Cartón**: Ingresa la cantidad de cartas recogidas (mínimo configurado, ej. 20) y presiona **Cartón**.
- **Modo Rápido**: Permite marcar +2, +4 o puntos personalizados directamente.
- **Deshacer**: Revierte la última anotación de la chica actual sin borrar la trazabilidad de auditoría.

## 3. Si falla el internet en el celular
- El indicador superior mostrará **Sin conexión** y **Pendientes: N**.
- Las jugadas pendientes se guardan en IndexedDB del dispositivo (no se muestran como confirmadas oficialmente hasta llegar al servidor).
- Al recuperar señal, pulsa **Sincronizar ahora** (o espera unos segundos). Si otro anotador ya registró puntos mientras estabas desconectado, el sistema mostrará el estado del servidor para resolver el conflicto con seguridad.
