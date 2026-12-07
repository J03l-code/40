# Reglamento del Cuarenta Ecuatoriano en J40

## Diferenciación Conceptual
- **Puntos**: Tantos acumulados dentro de una chica (objetivo tradicional: 40).
- **Chica**: Juego ganado al completar los 40 puntos reglamentarios.
- **Enfrentamiento / Partida**: Serie al mejor de 1, 3 o 5 chicas (configurable globalmente y por fase).
- **Ronda del torneo**: Etapa del campeonato.
- **Ronda (jugada)**: Tres o cuatro cartas iguales al inicio de la mano.

## Reglas Configurables y Versionadas (`tournament_rules`)
Cada torneo guarda su propia versión inmutable de reglamento (`snapshot_json`):
1. **Caída**: +2 pts (configurable).
2. **Limpia**: +2 pts (configurable).
3. **Caída y limpia**: +4 pts (configurable).
4. **Ronda**: +2 pts (3 iguales) / +4 pts (4 iguales).
5. **Regla de los 30**: A partir de 30 puntos (configurable) se bloquea el canto de ronda.
6. **Regla del 38 ("38 no juega")**: Desde 38 puntos, únicamente una **Caída** o **Caída y limpia** válida puede cerrar la chica en 40. Limpias, rondas, cartón o puntos directos quedan bloqueados en modo reglamentario.
7. **Desbordamiento desde 36**: Configurable; por defecto una jugada válida desde 36 (ej. +4 caída y limpia) cierra exactamente en 40.
8. **Cartón**: Configurable (por defecto desde 20 cartas: 6 pts base + 1 pt por carta extra).
9. **Zapatero**: Marca automáticamente cuando la pareja perdedora queda en 0 puntos (o bajo el umbral configurado).
10. **Dos modos de uso**: *Modo Reglamentario* (validación estricta) y *Marcador Rápido* (anotación ágil directa).
