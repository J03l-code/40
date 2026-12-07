# Manual del Organizador y Usuario B40

## 1. Crear o unirse a un campeonato
- **Con cuenta**: Regístrate en `/registrarse` e inicia sesión para guardar todo tu historial en `/panel` y continuar desde cualquier dispositivo.
- **Modalidad rápida**: Entra en `/torneos/rapido` sin crear cuenta. Guarda el **código de acceso** (`B40-...`) y la **clave privada de recuperación** (`B40R-...`) para recuperar o vincular el campeonato a tu cuenta más adelante desde `/recuperar`.

## 2. Asistente de creación en 6 pasos
1. **Información general**: Nombre, fecha, sede, logo y visibilidad (`Público`, `Solo con enlace`, `Privado`).
2. **Parejas**: Registro individual o importación masiva desde texto/CSV (`Jugador 1, Jugador 2`).
3. **Formato**: Eliminación directa, Todos contra todos, Suizo, Fase de grupos o Doble eliminación. Usa el **Asistente de recomendación** si tienes mesas y tiempo limitados.
4. **Reglamento**: Ajusta puntos objetivo (40), mejor de 1/3/5 chicas (global o por fase), caída, limpia, ronda, regla del 30, regla del 38 y cartón.
5. **Mesas y barajas**: Define mesas disponibles y barajas físicas (el sistema nunca supera `min(mesas, barajas)` en juego simultáneo).
6. **Revisión y lanzamiento**: Verifica partidos, BYEs, duración aproximada y confirma.

## 3. Partidas ya iniciadas físicamente (Editor Inteligente)
En `/torneos/{slug}/llaves`, utiliza **Editor inteligente de llaves**: selecciona las parejas que ya están jugando en cada mesa, pulsa **Vista previa** para revisar cómo se reorganizan las parejas restantes y el pase directo (BYE), y confirma.
