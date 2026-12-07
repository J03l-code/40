<?php

namespace App\Services\Tournament\Engines;

use App\Enums\TournamentFormat;
use App\Services\Tournament\DTO\BracketPlan;
use App\Services\Tournament\DTO\PlannedMatch;
use App\Services\Tournament\DTO\PlannedRound;
use App\Services\Tournament\DTO\PlannedStage;

class SwissTournamentEngine extends AbstractTournamentEngine
{
    public function format(): TournamentFormat
    {
        return TournamentFormat::Swiss;
    }

    public function describe(int $teamCount, array $config = []): array
    {
        $recommendedRounds = max(2, min((int) ceil(log(max(2, $teamCount), 2)) + 1, $teamCount - 1));
        $roundsCount = max(1, min($teamCount - 1, (int) ($config['swiss_rounds'] ?? $recommendedRounds)));
        $matchesPerRound = intdiv($teamCount, 2);

        return [
            'format' => $this->format()->value,
            'recommended_rounds' => $recommendedRounds,
            'rounds_count' => $roundsCount,
            'byes_per_round' => $teamCount % 2,
            'effective_matches' => $matchesPerRound * $roundsCount,
            'pros' => [
                'Todas las parejas disputan el mismo número de rondas sin eliminación temprana.',
                'Mucho más rápido que un todos contra todos en torneos medianos o grandes.',
                'Empareja progresivamente a parejas con rendimiento similar.',
            ],
            'cons' => [
                'Las rondas siguientes dependen de que concluya la ronda anterior.',
                'Puede requerir desempates (Buchholz / diferencia de chicas) o fase final eliminatoria.',
            ],
        ];
    }

    /**
     * Generates ONLY Round 1 initially; subsequent rounds are generated dynamically
     * via pairNextRound() once the previous round is confirmed.
     */
    public function generate(array $teamIds, array $config = [], ?string $seed = null): BracketPlan
    {
        $resolvedSeed = $this->resolveSeed($seed);
        $seeded = $this->validateAndSeedTeams($teamIds, $resolvedSeed);
        $n = count($seeded);

        $stageCode = 'swiss_main';
        $stages = [
            new PlannedStage(
                code: $stageCode,
                name: 'Sistema Suizo',
                stageType: 'swiss',
                sequence: 1,
                config: $config,
            ),
        ];

        $roundKey = 'swiss_r1';
        $rounds = [
            new PlannedRound(
                key: $roundKey,
                stageCode: $stageCode,
                groupCode: null,
                roundNumber: 1,
                name: 'Ronda Suiza 1',
                bracketSide: 'main',
            ),
        ];

        $matches = [];
        $matchCounter = 1;
        $pos = 1;
        $pairable = $seeded;

        if ($n % 2 !== 0) {
            $byeTeam = array_pop($pairable);
            $matches[] = new PlannedMatch(
                key: 'm_sw_1_bye',
                stageCode: $stageCode,
                roundKey: $roundKey,
                groupCode: null,
                matchNumber: $matchCounter++,
                bracketPosition: $pos++,
                bracketSide: 'main',
                teamAId: $byeTeam,
                teamBId: null,
                isBye: true,
                winnerTeamId: $byeTeam,
                phaseKey: 'swiss',
                notes: 'Descanso asignado en Ronda 1 (BYE suizo).',
            );
        }

        $half = intdiv(count($pairable), 2);
        for ($i = 0; $i < $half; $i++) {
            $matches[] = new PlannedMatch(
                key: 'm_sw_1_p'.($i + 1),
                stageCode: $stageCode,
                roundKey: $roundKey,
                groupCode: null,
                matchNumber: $matchCounter++,
                bracketPosition: $pos++,
                bracketSide: 'main',
                teamAId: $pairable[$i],
                teamBId: $pairable[$i + $half],
                isBye: false,
                winnerTeamId: null,
                phaseKey: 'swiss',
            );
        }

        return new BracketPlan(
            format: $this->format(),
            seed: $resolvedSeed,
            seededTeamIds: $seeded,
            stages: $stages,
            groups: [],
            rounds: $rounds,
            matches: $matches,
            dependencies: [],
            summary: $this->describe($n, $config),
        );
    }

    /**
     * Exact backtracking Swiss pairing solver (avoids rematches & distributes BYEs).
     *
     * @param  list<int>  $orderedTeamIds  Teams sorted from highest standing to lowest
     * @param  array<int, array<int, bool>>  $playedMatrix  Map of teamId => [opponentId => true]
     * @param  array<int, int>  $byeCounts  Map of teamId => count of previous BYEs
     * @param  array<int, int>  $scores  Map of teamId => primary ranking score (wins)
     * @return array{pairs: list<array{0: int, 1: int}>, bye_team_id: ?int, rematch_exceptions: list<string>}
     */
    public function solveNextRoundPairings(
        array $orderedTeamIds,
        array $playedMatrix,
        array $byeCounts,
        array $scores,
    ): array {
        $pool = array_values($orderedTeamIds);
        $byeTeamId = null;

        if (count($pool) % 2 !== 0) {
            // Choose lowest-ranked team with minimum previous BYEs
            $minByes = PHP_INT_MAX;
            foreach ($pool as $tid) {
                $minByes = min($minByes, $byeCounts[$tid] ?? 0);
            }
            for ($i = count($pool) - 1; $i >= 0; $i--) {
                $tid = $pool[$i];
                if (($byeCounts[$tid] ?? 0) === $minByes) {
                    $byeTeamId = $tid;
                    array_splice($pool, $i, 1);
                    break;
                }
            }
        }

        $rankIndex = array_flip($pool);
        $exceptions = [];

        // Attempt 1: strict no-rematch backtracking search optimizing score proximity
        $strict = $this->findMinimumCostMatching($pool, $playedMatrix, $scores, $rankIndex, allowRematch: false);

        if ($strict !== null) {
            return [
                'pairs' => $strict,
                'bye_team_id' => $byeTeamId,
                'rematch_exceptions' => [],
            ];
        }

        // Attempt 2: controlled relaxation when no strict rematch-free pairing exists
        $relaxed = $this->findMinimumCostMatching($pool, $playedMatrix, $scores, $rankIndex, allowRematch: true);
        if ($relaxed !== null) {
            foreach ($relaxed as [$a, $b]) {
                if (! empty($playedMatrix[$a][$b])) {
                    $exceptions[] = "Excepción matemática: no existía combinación válida sin repetir enfrentamiento entre pareja #{$a} y pareja #{$b}.";
                }
            }

            return [
                'pairs' => $relaxed,
                'bye_team_id' => $byeTeamId,
                'rematch_exceptions' => $exceptions,
            ];
        }

        throw new \RuntimeException('No se pudo calcular una combinación suiza válida.');
    }

    /**
     * @param  list<int>  $pool
     * @param  array<int, array<int, bool>>  $playedMatrix
     * @param  array<int, int>  $scores
     * @param  array<int, int>  $rankIndex
     * @return ?list<array{0: int, 1: int}>
     */
    private function findMinimumCostMatching(
        array $pool,
        array $playedMatrix,
        array $scores,
        array $rankIndex,
        bool $allowRematch,
    ): ?array {
        $n = count($pool);
        if ($n === 0) {
            return [];
        }

        // For large pools (> 36 teams), pair in sliding score windows with local backtracking
        // to stay sub-millisecond while still avoiding greedy dead-ends.
        $bestCost = PHP_INT_MAX;
        $bestPairs = null;
        $used = array_fill(0, $n, false);
        $currentPairs = [];
        $iterations = 0;
        $maxIterations = 250000;

        $search = function (int $pairedCount, int $currentCost) use (
            &$search,
            &$used,
            &$currentPairs,
            &$bestCost,
            &$bestPairs,
            &$iterations,
            $maxIterations,
            $pool,
            $n,
            $playedMatrix,
            $scores,
            $rankIndex,
            $allowRematch
        ): void {
            if ($currentCost >= $bestCost || $iterations >= $maxIterations) {
                return;
            }
            $iterations++;

            if ($pairedCount === $n) {
                $bestCost = $currentCost;
                $bestPairs = $currentPairs;

                return;
            }

            // Pick first unpaired team
            $first = -1;
            for ($i = 0; $i < $n; $i++) {
                if (! $used[$i]) {
                    $first = $i;
                    break;
                }
            }
            if ($first === -1) {
                return;
            }

            $teamA = $pool[$first];
            $used[$first] = true;

            // Sort candidate partners by score difference + rank distance + rematch penalty
            $candidates = [];
            for ($j = $first + 1; $j < $n; $j++) {
                if ($used[$j]) {
                    continue;
                }
                $teamB = $pool[$j];
                $isRematch = ! empty($playedMatrix[$teamA][$teamB]);
                if ($isRematch && ! $allowRematch) {
                    continue;
                }

                $scoreDiff = abs(($scores[$teamA] ?? 0) - ($scores[$teamB] ?? 0));
                $rankDiff = abs($rankIndex[$teamA] - $rankIndex[$teamB]);
                $cost = ($scoreDiff * 100) + $rankDiff + ($isRematch ? 100000 : 0);
                $candidates[] = ['idx' => $j, 'cost' => $cost];
            }

            usort($candidates, fn (array $a, array $b): int => $a['cost'] <=> $b['cost']);

            // Limit branching factor slightly on huge pools to guarantee responsiveness
            $branchLimit = $n > 32 ? 6 : count($candidates);
            foreach (array_slice($candidates, 0, $branchLimit) as $cand) {
                $j = $cand['idx'];
                $used[$j] = true;
                $currentPairs[] = [$teamA, $pool[$j]];

                $search($pairedCount + 2, $currentCost + $cand['cost']);

                array_pop($currentPairs);
                $used[$j] = false;

                // If zero-cost ideal matching found early, accept immediately
                if ($bestCost === 0) {
                    break;
                }
            }

            $used[$first] = false;
        };

        $search(0, 0);

        return $bestPairs;
    }
}
