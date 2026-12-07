<?php

namespace App\Services\Tournament\Engines;

use App\Enums\TournamentFormat;
use App\Services\Tournament\DTO\BracketPlan;
use App\Services\Tournament\DTO\PlannedMatch;
use App\Services\Tournament\DTO\PlannedRound;
use App\Services\Tournament\DTO\PlannedStage;

class RoundRobinEngine extends AbstractTournamentEngine
{
    public function format(): TournamentFormat
    {
        return TournamentFormat::RoundRobin;
    }

    public function describe(int $teamCount, array $config = []): array
    {
        $legs = max(1, min(2, (int) ($config['round_robin_legs'] ?? 1)));
        $isOdd = $teamCount % 2 !== 0;
        $roundsPerLeg = $isOdd ? $teamCount : ($teamCount - 1);
        $matchesPerLeg = intdiv($teamCount * ($teamCount - 1), 2);

        return [
            'format' => $this->format()->value,
            'legs' => $legs,
            'byes_per_round' => $isOdd ? 1 : 0,
            'effective_matches' => $matchesPerLeg * $legs,
            'rounds_count' => $roundsPerLeg * $legs,
            'pros' => [
                'Máxima justicia deportiva: todas las parejas se enfrentan entre sí.',
                'Ninguna pareja queda eliminada tras una sola partida.',
                'Descansos distribuidos uniformemente cuando el número de parejas es impar.',
            ],
            'cons' => [
                'Requiere mayor cantidad de enfrentamientos (N×(N-1)/2 por vuelta).',
                'Puede extender la duración total si existen pocas mesas.',
            ],
        ];
    }

    public function generate(array $teamIds, array $config = [], ?string $seed = null): BracketPlan
    {
        $resolvedSeed = $this->resolveSeed($seed);
        $seeded = $this->validateAndSeedTeams($teamIds, $resolvedSeed);
        $n = count($seeded);
        $legs = max(1, min(2, (int) ($config['round_robin_legs'] ?? 1)));

        $stageCode = 'round_robin_main';
        $stages = [
            new PlannedStage(
                code: $stageCode,
                name: 'Liga Todos Contra Todos',
                stageType: 'round_robin',
                sequence: 1,
                config: $config,
            ),
        ];

        $slots = $seeded;
        if ($n % 2 !== 0) {
            $slots[] = null; // BYE dummy slot
        }

        $m = count($slots);
        $roundsPerLeg = $m - 1;
        $half = intdiv($m, 2);

        $rounds = [];
        $matches = [];
        $matchCounter = 1;
        $globalRound = 1;

        for ($leg = 1; $leg <= $legs; $leg++) {
            $working = $slots;

            for ($r = 1; $r <= $roundsPerLeg; $r++) {
                $roundKey = "rr_r{$globalRound}";
                $rounds[] = new PlannedRound(
                    key: $roundKey,
                    stageCode: $stageCode,
                    groupCode: null,
                    roundNumber: $globalRound,
                    name: $legs > 1 ? "Jornada {$globalRound} (Vuelta {$leg})" : "Jornada {$globalRound}",
                    bracketSide: 'main',
                );

                $pos = 1;
                for ($i = 0; $i < $half; $i++) {
                    $a = $working[$i];
                    $b = $working[$m - 1 - $i];

                    if ($leg === 2) {
                        [$a, $b] = [$b, $a];
                    }

                    if ($a === null || $b === null) {
                        $restingTeam = $a ?? $b;
                        $matches[] = new PlannedMatch(
                            key: "m_rr_{$globalRound}_p{$pos}",
                            stageCode: $stageCode,
                            roundKey: $roundKey,
                            groupCode: null,
                            matchNumber: $matchCounter++,
                            bracketPosition: $pos++,
                            bracketSide: 'main',
                            teamAId: $restingTeam,
                            teamBId: null,
                            isBye: true,
                            winnerTeamId: $restingTeam,
                            phaseKey: 'round_robin',
                            notes: 'Jornada de descanso programado (sin puntos ni estadísticas).',
                        );
                    } else {
                        $matches[] = new PlannedMatch(
                            key: "m_rr_{$globalRound}_p{$pos}",
                            stageCode: $stageCode,
                            roundKey: $roundKey,
                            groupCode: null,
                            matchNumber: $matchCounter++,
                            bracketPosition: $pos++,
                            bracketSide: 'main',
                            teamAId: $a,
                            teamBId: $b,
                            isBye: false,
                            winnerTeamId: null,
                            phaseKey: 'round_robin',
                        );
                    }
                }

                // Circle rotation: keep index 0 fixed, rotate indices 1..m-1
                $last = array_pop($working);
                array_splice($working, 1, 0, [$last]);
                $globalRound++;
            }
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
}
