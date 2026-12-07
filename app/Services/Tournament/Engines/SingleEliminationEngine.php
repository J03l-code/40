<?php

namespace App\Services\Tournament\Engines;

use App\Enums\TournamentFormat;
use App\Services\Tournament\DTO\BracketPlan;
use App\Services\Tournament\DTO\PlannedDependency;
use App\Services\Tournament\DTO\PlannedMatch;
use App\Services\Tournament\DTO\PlannedRound;
use App\Services\Tournament\DTO\PlannedStage;

class SingleEliminationEngine extends AbstractTournamentEngine
{
    public function format(): TournamentFormat
    {
        return TournamentFormat::SingleElimination;
    }

    public function describe(int $teamCount, array $config = []): array
    {
        $b = $this->nextPowerOfTwo(max(2, $teamCount));
        $byes = $b - $teamCount;
        $rounds = (int) log($b, 2);
        $thirdPlace = (bool) ($config['third_place_match'] ?? false) && $teamCount >= 4;
        $effectiveMatches = ($teamCount - 1) + ($thirdPlace ? 1 : 0);

        return [
            'format' => $this->format()->value,
            'bracket_size' => $b,
            'byes' => $byes,
            'preliminary_matches' => $teamCount - ($b / 2),
            'effective_matches' => $effectiveMatches,
            'rounds_count' => $rounds,
            'pros' => [
                'Campeonato ágil con menor duración total.',
                'Cada partida define una clasificación directa.',
                'Ideal cuando hay muchas parejas o tiempo limitado.',
            ],
            'cons' => [
                'Las parejas eliminadas en primera ronda juegan solo una partida.',
                'Con cantidades que no son potencia de 2 algunas parejas reciben pase directo (BYE).',
            ],
        ];
    }

    public function generate(array $teamIds, array $config = [], ?string $seed = null): BracketPlan
    {
        $resolvedSeed = $this->resolveSeed($seed);
        $seeded = $this->validateAndSeedTeams($teamIds, $resolvedSeed);
        $n = count($seeded);
        $bracketSize = $this->nextPowerOfTwo($n);
        $totalRounds = (int) log($bracketSize, 2);
        $byesCount = $bracketSize - $n;

        $stageCode = 'single_elim_main';
        $stages = [
            new PlannedStage(
                code: $stageCode,
                name: 'Cuadro Principal',
                stageType: 'single_elimination',
                sequence: 1,
                config: $config,
            ),
        ];

        $rounds = [];
        $matches = [];
        $dependencies = [];
        $matchCounter = 1;

        // Round 1 pairing using balanced bracket order
        $order = $this->standardBracketOrder($bracketSize);
        $round1Key = 'r1';
        $rounds[] = new PlannedRound(
            key: $round1Key,
            stageCode: $stageCode,
            groupCode: null,
            roundNumber: 1,
            name: $this->eliminationRoundName(1, $totalRounds, $bracketSize / 2, $byesCount > 0),
            bracketSide: 'main',
        );

        /** @var array<int, array<int, PlannedMatch>> $grid */
        $grid = [];
        $pairCountR1 = intdiv($bracketSize, 2);

        for ($p = 0; $p < $pairCountR1; $p++) {
            $seedA = $order[$p * 2];
            $seedB = $order[$p * 2 + 1];

            $teamA = $seedA <= $n ? $seeded[$seedA - 1] : null;
            $teamB = $seedB <= $n ? $seeded[$seedB - 1] : null;

            // Never have empty vs empty because bracketSize/2 < n
            $isBye = ($teamA === null || $teamB === null);
            $winnerId = $isBye ? ($teamA ?? $teamB) : null;

            $match = new PlannedMatch(
                key: 'm_r1_p'.($p + 1),
                stageCode: $stageCode,
                roundKey: $round1Key,
                groupCode: null,
                matchNumber: $matchCounter++,
                bracketPosition: $p + 1,
                bracketSide: 'main',
                teamAId: $teamA ?? $teamB,
                teamBId: $teamA !== null && $teamB !== null ? $teamB : null,
                isBye: $isBye,
                winnerTeamId: $winnerId,
                phaseKey: $this->eliminationPhaseKey(1, $totalRounds),
                notes: $isBye ? 'Pase directo (BYE) asignado por sorteo equilibrado.' : null,
            );

            $grid[1][$p + 1] = $match;
            $matches[] = $match;
        }

        // Subsequent rounds
        for ($r = 2; $r <= $totalRounds; $r++) {
            $roundKey = "r{$r}";
            $matchesInRound = intdiv($bracketSize, (int) pow(2, $r));
            $rounds[] = new PlannedRound(
                key: $roundKey,
                stageCode: $stageCode,
                groupCode: null,
                roundNumber: $r,
                name: $this->eliminationRoundName($r, $totalRounds, $matchesInRound, false),
                bracketSide: 'main',
            );

            for ($p = 1; $p <= $matchesInRound; $p++) {
                $leftParent = $grid[$r - 1][($p * 2) - 1];
                $rightParent = $grid[$r - 1][$p * 2];

                $teamA = $leftParent->isBye ? $leftParent->winnerTeamId : null;
                $teamB = $rightParent->isBye ? $rightParent->winnerTeamId : null;

                $match = new PlannedMatch(
                    key: "m_r{$r}_p{$p}",
                    stageCode: $stageCode,
                    roundKey: $roundKey,
                    groupCode: null,
                    matchNumber: $matchCounter++,
                    bracketPosition: $p,
                    bracketSide: 'main',
                    teamAId: $teamA,
                    teamBId: $teamB,
                    isBye: false,
                    winnerTeamId: null,
                    phaseKey: $this->eliminationPhaseKey($r, $totalRounds),
                );

                $grid[$r][$p] = $match;
                $matches[] = $match;

                $dependencies[] = new PlannedDependency(
                    sourceMatchKey: $leftParent->key,
                    targetMatchKey: $match->key,
                    outcomeType: 'winner',
                    targetSlot: 'team_a',
                );
                $dependencies[] = new PlannedDependency(
                    sourceMatchKey: $rightParent->key,
                    targetMatchKey: $match->key,
                    outcomeType: 'winner',
                    targetSlot: 'team_b',
                );
            }
        }

        // Optional Third Place match
        $thirdPlace = (bool) ($config['third_place_match'] ?? false) && $n >= 4 && $totalRounds >= 2;
        if ($thirdPlace) {
            $semiRound = $totalRounds - 1;
            $semi1 = $grid[$semiRound][1];
            $semi2 = $grid[$semiRound][2];

            $tpRoundKey = 'r_third_place';
            $rounds[] = new PlannedRound(
                key: $tpRoundKey,
                stageCode: $stageCode,
                groupCode: null,
                roundNumber: $totalRounds,
                name: 'Tercer Puesto',
                bracketSide: 'third_place',
            );

            $tpMatch = new PlannedMatch(
                key: 'm_third_place',
                stageCode: $stageCode,
                roundKey: $tpRoundKey,
                groupCode: null,
                matchNumber: $matchCounter++,
                bracketPosition: 1,
                bracketSide: 'third_place',
                teamAId: null,
                teamBId: null,
                isBye: false,
                winnerTeamId: null,
                phaseKey: 'third_place',
            );

            $matches[] = $tpMatch;
            $dependencies[] = new PlannedDependency($semi1->key, $tpMatch->key, 'loser', 'team_a');
            $dependencies[] = new PlannedDependency($semi2->key, $tpMatch->key, 'loser', 'team_b');
        }

        return new BracketPlan(
            format: $this->format(),
            seed: $resolvedSeed,
            seededTeamIds: $seeded,
            stages: $stages,
            groups: [],
            rounds: $rounds,
            matches: $matches,
            dependencies: $dependencies,
            summary: $this->describe($n, $config),
        );
    }
}
