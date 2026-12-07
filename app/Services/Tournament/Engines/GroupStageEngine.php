<?php

namespace App\Services\Tournament\Engines;

use App\Enums\TournamentFormat;
use App\Services\Tournament\DTO\BracketPlan;
use App\Services\Tournament\DTO\PlannedDependency;
use App\Services\Tournament\DTO\PlannedGroup;
use App\Services\Tournament\DTO\PlannedMatch;
use App\Services\Tournament\DTO\PlannedRound;
use App\Services\Tournament\DTO\PlannedStage;

class GroupStageEngine extends AbstractTournamentEngine
{
    public function __construct(
        private readonly RoundRobinEngine $roundRobinEngine = new RoundRobinEngine,
        private readonly SingleEliminationEngine $singleElimEngine = new SingleEliminationEngine,
    ) {}

    public function format(): TournamentFormat
    {
        return TournamentFormat::GroupStage;
    }

    public function describe(int $teamCount, array $config = []): array
    {
        $groupCount = $this->resolveGroupCount($teamCount, $config);
        $baseSize = intdiv($teamCount, $groupCount);
        $extra = $teamCount % $groupCount;

        $groupMatches = 0;
        for ($g = 0; $g < $groupCount; $g++) {
            $size = $baseSize + ($g < $extra ? 1 : 0);
            $groupMatches += intdiv($size * ($size - 1), 2);
        }

        $qualifiers = $this->resolveTotalQualifiers($teamCount, $groupCount, $config);
        $knockoutMatches = $qualifiers >= 2 ? ($qualifiers - 1) : 0;

        return [
            'format' => $this->format()->value,
            'group_count' => $groupCount,
            'min_group_size' => $baseSize,
            'max_group_size' => $baseSize + ($extra > 0 ? 1 : 0),
            'qualifiers_total' => $qualifiers,
            'group_matches' => $groupMatches,
            'knockout_matches' => $knockoutMatches,
            'effective_matches' => $groupMatches + $knockoutMatches,
            'rounds_count' => ($baseSize + ($extra > 0 ? 1 : 0) - 1) + ($qualifiers >= 2 ? (int) ceil(log($qualifiers, 2)) : 0),
            'pros' => [
                'Garantiza varias partidas por pareja en fase de grupos antes de las llaves finales.',
                'Genera emoción progresiva hacia cuartos, semifinales y final.',
            ],
            'cons' => [
                'Si los grupos tienen tamaños distintos, la clasificación entre grupos debe usar criterios normalizados.',
            ],
        ];
    }

    public function generate(array $teamIds, array $config = [], ?string $seed = null): BracketPlan
    {
        $resolvedSeed = $this->resolveSeed($seed);
        $seeded = $this->validateAndSeedTeams($teamIds, $resolvedSeed);
        $n = count($seeded);

        $groupCount = $this->resolveGroupCount($n, $config);
        $groupStageCode = 'groups_stage';
        $stages = [
            new PlannedStage(
                code: $groupStageCode,
                name: 'Fase de Grupos',
                stageType: 'groups',
                sequence: 1,
                config: $config,
            ),
        ];

        // Serpentine balanced distribution (max size diff <= 1)
        /** @var array<int, list<int>> $buckets */
        $buckets = array_fill(0, $groupCount, []);
        foreach ($seeded as $idx => $teamId) {
            $cycle = intdiv($idx, $groupCount);
            $pos = $idx % $groupCount;
            $groupIdx = ($cycle % 2 === 0) ? $pos : ($groupCount - 1 - $pos);
            $buckets[$groupIdx][] = $teamId;
        }

        $groups = [];
        $rounds = [];
        $matches = [];
        $dependencies = [];
        $matchCounter = 1;
        $letters = range('A', 'Z');

        foreach ($buckets as $gIdx => $groupTeams) {
            $letter = $letters[$gIdx] ?? (string) ($gIdx + 1);
            $groupCode = "G{$letter}";
            $groups[] = new PlannedGroup(
                stageCode: $groupStageCode,
                code: $groupCode,
                name: "Grupo {$letter}",
                sequence: $gIdx + 1,
                teamIds: $groupTeams,
            );

            $rrPlan = $this->roundRobinEngine->generate($groupTeams, ['round_robin_legs' => 1], $resolvedSeed."_{$groupCode}");
            // Note: preserve exact bucket ordering by regenerating without re-shuffling?
            // All teams in bucket already came from the reproducible seeded draw.

            $roundMap = [];
            foreach ($rrPlan->rounds as $rrRound) {
                $rKey = "{$groupCode}_{$rrRound->key}";
                $roundMap[$rrRound->key] = $rKey;
                $rounds[] = new PlannedRound(
                    key: $rKey,
                    stageCode: $groupStageCode,
                    groupCode: $groupCode,
                    roundNumber: $rrRound->roundNumber,
                    name: "Grupo {$letter} · {$rrRound->name}",
                    bracketSide: 'main',
                );
            }

            foreach ($rrPlan->matches as $rrMatch) {
                $matches[] = new PlannedMatch(
                    key: "{$groupCode}_{$rrMatch->key}",
                    stageCode: $groupStageCode,
                    roundKey: $roundMap[$rrMatch->roundKey],
                    groupCode: $groupCode,
                    matchNumber: $matchCounter++,
                    bracketPosition: $rrMatch->bracketPosition,
                    bracketSide: 'main',
                    teamAId: $rrMatch->teamAId,
                    teamBId: $rrMatch->teamBId,
                    isBye: $rrMatch->isBye,
                    winnerTeamId: $rrMatch->winnerTeamId,
                    phaseKey: 'groups',
                    notes: $rrMatch->notes,
                );
            }
        }

        // Optional Knockout stage shell (populated automatically when Group Stage completes)
        $qualifiersCount = $this->resolveTotalQualifiers($n, $groupCount, $config);
        if ($qualifiersCount >= 2) {
            $koStageCode = 'knockout_stage';
            $stages[] = new PlannedStage(
                code: $koStageCode,
                name: 'Fase Eliminatoria',
                stageType: 'single_elimination',
                sequence: 2,
                config: [
                    'qualifiers_count' => $qualifiersCount,
                    'third_place_match' => (bool) ($config['third_place_match'] ?? false),
                ],
            );

            // Build placeholder bracket tree using virtual slot indices, clearing teams until groups finish
            $virtualTeams = range(1, $qualifiersCount);
            $koPlan = $this->singleElimEngine->generate($virtualTeams, [
                'third_place_match' => (bool) ($config['third_place_match'] ?? false),
            ], 'KO_TEMPLATE');

            $koRoundMap = [];
            foreach ($koPlan->rounds as $koRound) {
                $rKey = "ko_{$koRound->key}";
                $koRoundMap[$koRound->key] = $rKey;
                $rounds[] = new PlannedRound(
                    key: $rKey,
                    stageCode: $koStageCode,
                    groupCode: null,
                    roundNumber: $koRound->roundNumber,
                    name: $koRound->name,
                    bracketSide: $koRound->bracketSide,
                );
            }

            $koMatchKeyMap = [];
            foreach ($koPlan->matches as $koMatch) {
                $newKey = "ko_{$koMatch->key}";
                $koMatchKeyMap[$koMatch->key] = $newKey;
                $matches[] = new PlannedMatch(
                    key: $newKey,
                    stageCode: $koStageCode,
                    roundKey: $koRoundMap[$koMatch->roundKey],
                    groupCode: null,
                    matchNumber: $matchCounter++,
                    bracketPosition: $koMatch->bracketPosition,
                    bracketSide: $koMatch->bracketSide,
                    teamAId: null,
                    teamBId: null,
                    isBye: $koMatch->isBye,
                    winnerTeamId: null,
                    phaseKey: $koMatch->phaseKey,
                    notes: 'Se asignará automáticamente al concluir la fase de grupos.',
                );
            }

            foreach ($koPlan->dependencies as $dep) {
                $dependencies[] = new PlannedDependency(
                    sourceMatchKey: $koMatchKeyMap[$dep->sourceMatchKey],
                    targetMatchKey: $koMatchKeyMap[$dep->targetMatchKey],
                    outcomeType: $dep->outcomeType,
                    targetSlot: $dep->targetSlot,
                );
            }
        }

        return new BracketPlan(
            format: $this->format(),
            seed: $resolvedSeed,
            seededTeamIds: $seeded,
            stages: $stages,
            groups: $groups,
            rounds: $rounds,
            matches: $matches,
            dependencies: $dependencies,
            summary: $this->describe($n, $config),
        );
    }

    private function resolveGroupCount(int $teamCount, array $config): int
    {
        $requested = (int) ($config['group_count'] ?? 0);
        if ($requested >= 2 && $requested <= intdiv($teamCount, 2)) {
            return $requested;
        }

        if ($teamCount <= 5) {
            return 1;
        }
        if ($teamCount <= 11) {
            return 2;
        }
        if ($teamCount <= 19) {
            return 4;
        }

        return max(2, min(16, (int) round($teamCount / 4)));
    }

    private function resolveTotalQualifiers(int $teamCount, int $groupCount, array $config): int
    {
        $perGroup = max(1, (int) ($config['qualifiers_per_group'] ?? 2));
        $bestRunners = max(0, (int) ($config['best_runners_up'] ?? 0));
        $bestThirds = max(0, (int) ($config['best_thirds'] ?? 0));

        $total = ($groupCount * $perGroup) + $bestRunners + $bestThirds;

        return min($teamCount, max(2, $total));
    }
}
