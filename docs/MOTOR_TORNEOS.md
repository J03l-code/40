# Motor Inteligente de Torneos (`App\Services\Tournament`)

## 1. Principios Matemáticos e Invariantes

1. **Sorteo imparcial reproducible**: Se utiliza `\Random\Randomizer` con motor `Mt19937` inicializado desde `crc32($draw_seed)` guardado en `tournaments.draw_seed`.
2. **Sin auto-enfrentamientos ni duplicaciones**: Cada pareja se valida como única antes de generar el plan.
3. **Pases directos reales (BYE)**: Nunca generan estadísticas ficticias (ni 40-0 ni chicas ganadas); se registran con `is_bye = true` y `status = bye`.
4. **Grafo acíclico (DAG)**: Las dependencias `winner`/`loser` entre enfrentamientos se verifican como estrictamente acíclicas.

## 2. Modalidades Implementadas

### Eliminación Directa (`SingleEliminationEngine`)
- Para $N$ parejas: $B = 2^{\lceil \log_2 N \rceil}$, $\text{BYES} = B - N$, enfrentamientos efectivos $= N - 1$ (más 1 opcional de 3er puesto).
- Emparejamiento clásico equilibrado `[1, B, ...]` garantizando que $B/2 < N \implies$ nunca existen cruces vacío contra vacío.

### Todos contra Todos (`RoundRobinEngine`)
- Método circular (polígono de Berger). Para $N$ impar agrega un descanso rotativo.
- Genera exactamente $N(N-1)/2$ enfrentamientos por vuelta.

### Sistema Suizo (`SwissTournamentEngine`)
- Ronda 1 por sorteo reproducible.
- Rondas $2\dots k$: **Solver de búsqueda exacta con backtracking** (`solveNextRoundPairings`) que empareja por cercanía de puntaje/posición, evita repetir rivales y rota el BYE hacia la pareja elegible mejor ubicada sin descanso previo. Registra excepción explícita solo si matemáticamente no existe combinación sin revancha.

### Fase de Grupos (`GroupStageEngine`)
- Distribución serpentina garantizando $\max(\text{tamaño}) - \min(\text{tamaño}) \le 1$.
- Clasificación cruzada (A1 vs B2, B1 vs A2) evitando enfrentamientos inmediatos del mismo grupo en la primera ronda eliminatoria.
- Cuando existen grupos desiguales, los mejores segundos/terceros se ordenan mediante `% de victorias` y `diferencia media de puntos por partido`.

### Doble Eliminación (`DoubleEliminationEngine`)
- Cuadro de Ganadores + Cuadro de Perdedores con **contracción topológica del DAG** para cualquier $N \ge 3$ (incluyendo no potencias de 2 como 5, 6, 7, 9, 12): elimina nodos sin alimentadores reales y simplifica alimentadores únicos, garantizando $2(N-1)$ enfrentamientos base más reinicio condicional de Gran Final si el campeón de perdedores vence al invicto de ganadores.

### Edición Inteligente con Partidas Bloqueadas (`BracketEditorService`)
- Permite fijar partidas físicas ya iniciadas en mesa (`is_locked = true`), validar compatibilidad sin conflictos de mesa o pareja duplicada, previsualizar y reorganizar al resto de parejas + BYE sin destruir el cuadro.

## 3. Especificación de Estados de Enfrentamiento

```mermaid
stateDiagram-v2
    [*] --> pending: Creado con slot por definir
    [*] --> scheduled: Ambas parejas asignadas
    [*] --> bye: Pase directo
    pending --> scheduled: Se completan ambos rivales
    scheduled --> in_progress: Inicia juego / primer punto
    in_progress --> awaiting_confirmation: Termina serie (si requiere confirmación)
    in_progress --> completed: Termina serie (confirmación automática)
    awaiting_confirmation --> completed: Organizador/Juez confirma
    completed --> scheduled: Corrección administrativa con invalidación
```
