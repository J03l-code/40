<?php

namespace App\Services\Tournament\Engines;

use App\Enums\TournamentFormat;
use App\Services\Tournament\DTO\BracketPlan;
use App\Services\Tournament\DTO\PlannedDependency;
use App\Services\Tournament\DTO\PlannedMatch;
use App\Services\Tournament\DTO\PlannedRound;
use App\Services\Tournament\DTO\PlannedStage;

class DoubleEliminationEngine extends AbstractTournamentEngine
{
    public function format(): TournamentFormat
    {
        return TournamentFormat::DoubleElimination;
    }

    public function describe(int $teamCount, array $config = []): array
    {
        $reset = (bool) ($config['double_elim_grand_final_reset'] ?? true);
        $b = $this->nextPowerOfTwo(max(2, $teamCount));
        $wbRounds = (int) log($b, 2);
        $lbRounds = max(1, 2 * ($wbRounds - 1));
        $baseMatches = 2 * ($teamCount - 1);

        return [
            'format' => $this->format()->value,
            'bracket_size' => $b,
            'byes' => $b - $teamCount,
            'wb_rounds' => $wbRounds,
            'lb_rounds' => $lbRounds,
            'effective_matches' => $baseMatches,
            'max_matches_with_reset' => $reset ? $baseMatches + 1 : $baseMatches,
            'rounds_count' => $wbRounds + $lbRounds + ($reset ? 2 : 1),
            'pros' => [
                'Ninguna pareja queda eliminada tras perder una sola partida.',
                'Compensa cruces difíciles iniciales mediante el cuadro de perdedores.',
            ],
            'cons' => [
                'Mayor duración (aproximadamente el doble de partidas que eliminación directa).',
                'Si el ganador de perdedores gana la Gran Final, puede requerirse partida de reinicio.',
            ],
        ];
    }

    public function generate(array $teamIds, array $config = [], ?string $seed = null): BracketPlan
    {
        $resolvedSeed = $this->resolveSeed($seed);
        $seeded = $this->validateAndSeedTeams($teamIds, $resolvedSeed);
        $n = count($seeded);
        $resetEnabled = (bool) ($config['double_elim_grand_final_reset'] ?? true);

        if ($n === 2) {
            return $this->generateTwoTeamFallback($seeded, $resolvedSeed, $resetEnabled, $config);
        }

        $b = $this->nextPowerOfTwo($n);
        $k = (int) log($b, 2); // WB rounds count >= 2

        $wbStageCode = 'winners_bracket';
        $lbStageCode = 'losers_bracket';
        $gfStageCode = 'grand_final_stage';

        $stages = [
            new PlannedStage($wbStageCode, 'Cuadro de Ganadores', 'double_elimination_winners', 1, $config),
            new PlannedStage($lbStageCode, 'Cuadro de Perdedores', 'double_elimination_losers', 2, $config),
            new PlannedStage($gfStageCode, 'Gran Final', 'double_elimination_final', 3, $config),
        ];

        $rounds = [];
        $dependencies = [];

        // 1. Build Winners Bracket (full B-slot tree, with BYEs in round 1)
        $order = $this->standardBracketOrder($b);
        /** @var array<string, array<string, mixed>> $nodes */
        $nodes = [];

        for ($p = 0; $p < intdiv($b, 2); $p++) {
            $seedA = $order[$p * 2];
            $seedB = $order[$p * 2 + 1];
            $teamA = $seedA <= $n ? $seeded[$seedA - 1] : null;
            $teamB = $seedB <= $n ? $seeded[$seedB - 1] : null;
            $isBye = ($teamA === null || $teamB === null);

            $key = 'wb_r1_p'.($p + 1);
            $nodes[$key] = [
                'key' => $key,
                'stage' => $wbStageCode,
                'roundNum' => 1,
                'roundName' => $k === 2 ? 'Ganadores · Semifinal' : 'Ganadores · Ronda 1',
                'side' => 'winners',
                'pos' => $p + 1,
                'teamA' => $teamA ?? $teamB,
                'teamB' => ($teamA !== null && $teamB !== null) ? $teamB : null,
                'isBye' => $isBye,
                'winnerId' => $isBye ? ($teamA ?? $teamB) : null,
                'phaseKey' => $this->eliminationPhaseKey(1, $k),
                'feeders' => [],
                'active' => true,
            ];
        }

        for ($r = 2; $r <= $k; $r++) {
            $count = intdiv($b, (int) pow(2, $r));
            for ($p = 1; $p <= $count; $p++) {
                $leftKey = 'wb_r'.($r - 1).'_p'.(($p * 2) - 1);
                $rightKey = 'wb_r'.($r - 1).'_p'.($p * 2);
                $key = "wb_r{$r}_p{$p}";

                $teamA = $nodes[$leftKey]['isBye'] ? $nodes[$leftKey]['winnerId'] : null;
                $teamB = $nodes[$rightKey]['isBye'] ? $nodes[$rightKey]['winnerId'] : null;

                $nodes[$key] = [
                    'key' => $key,
                    'stage' => $wbStageCode,
                    'roundNum' => $r,
                    'roundName' => $r === $k ? 'Final de Ganadores' : ($r === $k - 1 ? 'Ganadores · Semifinal' : "Ganadores · Ronda {$r}"),
                    'side' => 'winners',
                    'pos' => $p,
                    'teamA' => $teamA,
                    'teamB' => $teamB,
                    'isBye' => false,
                    'winnerId' => null,
                    'phaseKey' => $this->eliminationPhaseKey($r, $k),
                    'feeders' => [
                        'team_a' => ['source' => $leftKey, 'outcome' => 'winner'],
                        'team_b' => ['source' => $rightKey, 'outcome' => 'winner'],
                    ],
                    'active' => true,
                ];
            }
        }

        // 2. Build theoretical Losers Bracket (2*(k-1) rounds) and contract empty/single feeders!
        $lbTotalRounds = 2 * ($k - 1);
        $lbNodes = [];

        // LB Round 1: pairs losers of WB Round 1
        $lb1Count = intdiv($b, 4);
        for ($p = 1; $p <= $lb1Count; $p++) {
            $srcA = 'wb_r1_p'.(($p * 2) - 1);
            $srcB = 'wb_r1_p'.($p * 2);
            $key = "lb_r1_p{$p}";
            $lbNodes[$key] = [
                'key' => $key,
                'stage' => $lbStageCode,
                'roundNum' => 1,
                'roundName' => 'Perdedores · Ronda 1',
                'side' => 'losers',
                'pos' => $p,
                'feeders' => [
                    'team_a' => $nodes[$srcA]['isBye'] ? null : ['source' => $srcA, 'outcome' => 'loser'],
                    'team_b' => $nodes[$srcB]['isBye'] ? null : ['source' => $srcB, 'outcome' => 'loser'],
                ],
                'phaseKey' => 'losers_prelim',
            ];
        }

        $prevRoundCount = $lb1Count;
        for ($lr = 2; $lr <= $lbTotalRounds; $lr++) {
            $isDropDown = ($lr % 2 === 0);
            $wbSourceRound = intdiv($lr, 2) + 1;

            if ($isDropDown) {
                // Same count as previous LB round; WB losers drop down and cross-seed to avoid immediate rematches
                $count = $prevRoundCount;
                for ($p = 1; $p <= $count; $p++) {
                    $wbPos = $count > 1 ? (($count - $p) + 1) : 1; // Reverse order to avoid quick rematches
                    $wbSrc = "wb_r{$wbSourceRound}_p{$wbPos}";
                    $lbSrc = 'lb_r'.($lr - 1)."_p{$p}";
                    $key = "lb_r{$lr}_p{$p}";

                    $lbNodes[$key] = [
                        'key' => $key,
                        'stage' => $lbStageCode,
                        'roundNum' => $lr,
                        'roundName' => $lr === $lbTotalRounds ? 'Final de Perdedores' : "Perdedores · Ronda {$lr}",
                        'side' => 'losers',
                        'pos' => $p,
                        'feeders' => [
                            'team_a' => ['source' => $lbSrc, 'outcome' => 'winner'],
                            'team_b' => ['source' => $wbSrc, 'outcome' => 'loser'],
                        ],
                        'phaseKey' => $lr === $lbTotalRounds ? 'losers_final' : 'losers_bracket',
                    ];
                }
            } else {
                // Consolidation round: halves the count
                $count = intdiv($prevRoundCount, 2);
                for ($p = 1; $p <= $count; $p++) {
                    $leftSrc = 'lb_r'.($lr - 1).'_p'.(($p * 2) - 1);
                    $rightSrc = 'lb_r'.($lr - 1).'_p'.($p * 2);
                    $key = "lb_r{$lr}_p{$p}";

                    $lbNodes[$key] = [
                        'key' => $key,
                        'stage' => $lbStageCode,
                        'roundNum' => $lr,
                        'roundName' => "Perdedores · Ronda {$lr}",
                        'side' => 'losers',
                        'pos' => $p,
                        'feeders' => [
                            'team_a' => ['source' => $leftSrc, 'outcome' => 'winner'],
                            'team_b' => ['source' => $rightSrc, 'outcome' => 'winner'],
                        ],
                        'phaseKey' => 'losers_bracket',
                    ];
                }
                $prevRoundCount = $count;
            }
        }

        // Topological Contraction of LB nodes with 0 or 1 active feeders
        /** @var array<string, ?array{source: string, outcome: string}> $rewireMap */
        $rewireMap = [];
        $activeLbNodes = [];

        foreach ($lbNodes as $key => $lbNode) {
            $resolvedFeeders = [];
            foreach (['team_a', 'team_b'] as $slot) {
                $feeder = $lbNode['feeders'][$slot];
                if ($feeder === null) {
                    continue;
                }
                $src = $feeder['source'];
                if ($feeder['outcome'] === 'winner' && array_key_exists($src, $rewireMap)) {
                    $mapped = $rewireMap[$src];
                    if ($mapped !== null) {
                        $resolvedFeeders[] = $mapped;
                    }
                } else {
                    $resolvedFeeders[] = $feeder;
                }
            }

            if (count($resolvedFeeders) === 0) {
                // Empty node: produces nothing
                $rewireMap[$key] = null;
            } elseif (count($resolvedFeeders) === 1) {
                // Bypass single-feeder node cleanly
                $rewireMap[$key] = $resolvedFeeders[0];
            } else {
                $lbNode['feeders'] = [
                    'team_a' => $resolvedFeeders[0],
                    'team_b' => $resolvedFeeders[1],
                ];
                $lbNode['teamA'] = null;
                $lbNode['teamB'] = null;
                $lbNode['isBye'] = false;
                $lbNode['winnerId'] = null;
                $lbNode['active'] = true;
                $activeLbNodes[$key] = $lbNode;
            }
        }

        $lbFinalSource = "lb_r{$lbTotalRounds}_p1";
        $gfLeftSource = ['source' => "wb_r{$k}_p1", 'outcome' => 'winner'];
        $gfRightSource = $rewireMap[$lbFinalSource] ?? ['source' => $lbFinalSource, 'outcome' => 'winner'];

        $allNodes = array_merge($nodes, $activeLbNodes);

        // Grand Final
        $allNodes['gf_1'] = [
            'key' => 'gf_1',
            'stage' => $gfStageCode,
            'roundNum' => 1,
            'roundName' => 'Gran Final',
            'side' => 'grand_final',
            'pos' => 1,
            'teamA' => null,
            'teamB' => null,
            'isBye' => false,
            'winnerId' => null,
            'phaseKey' => 'grand_final',
            'feeders' => [
                'team_a' => $gfLeftSource,
                'team_b' => $gfRightSource,
            ],
            'active' => true,
        ];

        if ($resetEnabled) {
            $allNodes['gf_reset'] = [
                'key' => 'gf_reset',
                'stage' => $gfStageCode,
                'roundNum' => 2,
                'roundName' => 'Gran Final (Reinicio condicional)',
                'side' => 'grand_final',
                'pos' => 1,
                'teamA' => null,
                'teamB' => null,
                'isBye' => false,
                'winnerId' => null,
                'phaseKey' => 'grand_final',
                'feeders' => [],
                'active' => true,
                'notes' => 'Solo se disputa si el campeón del Cuadro de Perdedores gana la Gran Final.',
            ];
        }

        // Materialize Rounds, Matches, and Dependencies in clean order
        $roundRegistry = [];
        $matches = [];
        $matchCounter = 1;

        // Re-index LB round numbers sequentially after contraction
        $lbRoundsSeen = [];
        foreach ($allNodes as $node) {
            if ($node['side'] === 'losers') {
                $lbRoundsSeen[$node['roundNum']] = true;
            }
        }
        $lbRoundNumbers = array_keys($lbRoundsSeen);
        sort($lbRoundNumbers);
        $lbRoundRenumber = array_flip($lbRoundNumbers);

        foreach ($allNodes as $node) {
            $rNum = $node['side'] === 'losers'
                ? ($lbRoundRenumber[$node['roundNum']] + 1)
                : $node['roundNum'];

            $roundKey = "{$node['stage']}_{$rNum}";
            if (! isset($roundRegistry[$roundKey])) {
                $rName = $node['side'] === 'losers' && $node['roundName'] !== 'Final de Perdedores'
                    ? "Perdedores · Ronda {$rNum}"
                    : $node['roundName'];

                $roundRegistry[$roundKey] = new PlannedRound(
                    key: $roundKey,
                    stageCode: $node['stage'],
                    groupCode: null,
                    roundNumber: $rNum,
                    name: $rName,
                    bracketSide: $node['side'],
                );
            }

            $matches[] = new PlannedMatch(
                key: $node['key'],
                stageCode: $node['stage'],
                roundKey: $roundKey,
                groupCode: null,
                matchNumber: $matchCounter++,
                bracketPosition: $node['pos'],
                bracketSide: $node['side'],
                teamAId: $node['teamA'],
                teamBId: $node['teamB'],
                isBye: $node['isBye'],
                winnerTeamId: $node['winnerId'],
                phaseKey: $node['phaseKey'],
                notes: $node['notes'] ?? ($node['isBye'] ? 'Pase directo (BYE) en cuadro de ganadores.' : null),
            );

            foreach ($node['feeders'] as $slot => $feeder) {
                if ($feeder === null) {
                    continue;
                }
                $dependencies[] = new PlannedDependency(
                    sourceMatchKey: $feeder['source'],
                    targetMatchKey: $node['key'],
                    outcomeType: $feeder['outcome'],
                    targetSlot: $slot,
                );
            }
        }

        return new BracketPlan(
            format: $this->format(),
            seed: $resolvedSeed,
            seededTeamIds: $seeded,
            stages: $stages,
            groups: [],
            rounds: array_values($roundRegistry),
            matches: $matches,
            dependencies: $dependencies,
            summary: $this->describe($n, $config),
        );
    }

    /**
     * @param  list<int>  $seeded
     * @param  array<string, mixed>  $config
     */
    private function generateTwoTeamFallback(array $seeded, string $resolvedSeed, bool $resetEnabled, array $config): BracketPlan
    {
        $stageCode = 'grand_final_stage';
        $stages = [new PlannedStage($stageCode, 'Serie Final Doble Eliminación', 'double_elimination_final', 1, $config)];
        $rounds = [new PlannedRound('gf_r1', $stageCode, null, 1, 'Final', 'grand_final')];
        $matches = [
            new PlannedMatch('gf_1', $stageCode, 'gf_r1', null, 1, 1, 'grand_final', $seeded[0], $seeded[1], false, null, false, 'grand_final'),
        ];
        if ($resetEnabled) {
            $rounds[] = new PlannedRound('gf_r2', $stageCode, null, 2, 'Reinicio (si pierde invicto)', 'grand_final');
            $matches[] = new PlannedMatch('gf_reset', $stageCode, 'gf_r2', null, 2, 1, 'grand_final', null, null, false, null, false, 'grand_final', 'Solo se disputa si gana la pareja retadora.');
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
            summary: $this->describe(2, $config),
        );
    }
}
