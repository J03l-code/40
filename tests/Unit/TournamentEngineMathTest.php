<?php

namespace Tests\Unit;

use App\Services\Tournament\Engines\DoubleEliminationEngine;
use App\Services\Tournament\Engines\GroupStageEngine;
use App\Services\Tournament\Engines\RoundRobinEngine;
use App\Services\Tournament\Engines\SingleEliminationEngine;
use App\Services\Tournament\Engines\SwissTournamentEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TournamentEngineMathTest extends TestCase
{
    public static function teamCountsProvider(): array
    {
        $counts = [2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 15, 16, 17, 23, 31, 32, 33, 50, 63, 64, 65, 100, 128, 256];

        return array_map(fn (int $n): array => [$n], $counts);
    }

    #[DataProvider('teamCountsProvider')]
    public function test_single_elimination_mathematical_invariants(int $n): void
    {
        $engine = new SingleEliminationEngine;
        $teamIds = range(1, $n);
        $plan = $engine->generate($teamIds, ['third_place_match' => false], 'SEED-40');

        $realMatches = array_values(array_filter($plan->matches, fn ($m): bool => ! $m->isBye));
        $byeMatches = array_values(array_filter($plan->matches, fn ($m): bool => $m->isBye));

        // Exact N - 1 effective matches
        $this->assertCount($n - 1, $realMatches, "N={$n} must generate N-1 effective matches");

        // Next power of 2 minus N byes
        $b = 1;
        while ($b < $n) {
            $b *= 2;
        }
        $this->assertCount($b - $n, $byeMatches, "N={$n} must generate B-N BYEs");

        // All N teams appear in Round 1
        $seen = [];
        foreach ($plan->matches as $m) {
            if ($m->teamAId !== null && $m->teamBId !== null) {
                $this->assertNotSame($m->teamAId, $m->teamBId, 'No self-matches');
            }
            if ($m->isBye) {
                $this->assertNotNull($m->teamAId, 'BYE must have 1 real team, never empty vs empty');
                $this->assertNull($m->teamBId);
            }
            if ($m->roundKey === 'r1') {
                if ($m->teamAId !== null) {
                    $seen[] = $m->teamAId;
                }
                if ($m->teamBId !== null) {
                    $seen[] = $m->teamBId;
                }
            }
        }
        sort($seen);
        $this->assertSame($teamIds, $seen);

        // Reproducible seed
        $plan2 = $engine->generate($teamIds, ['third_place_match' => false], 'SEED-40');
        $this->assertSame($plan->seededTeamIds, $plan2->seededTeamIds);

        // Acyclic dependency DAG check
        $this->assertAcyclic($plan->matches, $plan->dependencies);
    }

    public function test_single_elimination_specific_mandatory_examples(): void
    {
        $engine = new SingleEliminationEngine;

        $cases = [
            3 => ['r1_real' => 1, 'byes' => 1, 'total_real' => 2],
            5 => ['r1_real' => 1, 'byes' => 3, 'total_real' => 4],
            6 => ['r1_real' => 2, 'byes' => 2, 'total_real' => 5],
            7 => ['r1_real' => 3, 'byes' => 1, 'total_real' => 6],
            8 => ['r1_real' => 4, 'byes' => 0, 'total_real' => 7],
            9 => ['r1_real' => 1, 'byes' => 7, 'total_real' => 8],
            12 => ['r1_real' => 4, 'byes' => 4, 'total_real' => 11],
        ];

        foreach ($cases as $n => $expected) {
            $plan = $engine->generate(range(1, $n), [], 'TEST');
            $r1Real = array_filter($plan->matches, fn ($m): bool => $m->roundKey === 'r1' && ! $m->isBye);
            $byes = array_filter($plan->matches, fn ($m): bool => $m->isBye);
            $totalReal = array_filter($plan->matches, fn ($m): bool => ! $m->isBye);

            $this->assertCount($expected['r1_real'], $r1Real, "R1 real matches for N={$n}");
            $this->assertCount($expected['byes'], $byes, "BYEs for N={$n}");
            $this->assertCount($expected['total_real'], $totalReal, "Total real matches for N={$n}");
        }
    }

    public function test_round_robin_pairings_and_counts(): void
    {
        $engine = new RoundRobinEngine;

        foreach ([4, 5, 7, 8, 12] as $n) {
            $plan = $engine->generate(range(1, $n), ['round_robin_legs' => 1], 'RR-SEED');
            $real = array_values(array_filter($plan->matches, fn ($m): bool => ! $m->isBye));

            $expectedMatches = intdiv($n * ($n - 1), 2);
            $this->assertCount($expectedMatches, $real, "Round Robin N={$n}");

            // Every pair meets once
            $pairs = [];
            foreach ($real as $m) {
                $this->assertNotSame($m->teamAId, $m->teamBId);
                $pair = [min($m->teamAId, $m->teamBId), max($m->teamAId, $m->teamBId)];
                $key = "{$pair[0]}-{$pair[1]}";
                $this->assertArrayNotHasKey($key, $pairs, "Duplicate pairing {$key} in N={$n}");
                $pairs[$key] = true;
            }
        }
    }

    public function test_double_elimination_non_power_of_two_and_dag(): void
    {
        $engine = new DoubleEliminationEngine;

        foreach ([3, 4, 5, 6, 7, 8, 9, 12, 16, 23] as $n) {
            $plan = $engine->generate(range(1, $n), ['double_elim_grand_final_reset' => true], 'DE-SEED');
            $realExclReset = array_values(array_filter(
                $plan->matches,
                fn ($m): bool => ! $m->isBye && $m->key !== 'gf_reset'
            ));

            $this->assertCount(2 * ($n - 1), $realExclReset, "Double elimination real matches excl reset for N={$n}");
            $this->assertAcyclic($plan->matches, $plan->dependencies);
        }
    }

    public function test_group_stage_balanced_groups(): void
    {
        $engine = new GroupStageEngine;

        foreach ([6, 7, 8, 11, 12, 17, 23] as $n) {
            $plan = $engine->generate(range(1, $n), ['qualifiers_per_group' => 2], 'GRP-SEED');
            $sizes = array_map(fn ($g): int => count($g->teamIds), $plan->groups);
            $this->assertLessThanOrEqual(1, max($sizes) - min($sizes), "Group size diff <= 1 for N={$n}");
            $this->assertSame($n, array_sum($sizes));
        }
    }

    public function test_swiss_backtracking_solver_avoids_rematches_and_rotates_byes(): void
    {
        $engine = new SwissTournamentEngine;
        $n = 7;
        $teams = range(1, $n);
        $played = [];
        $byeCounts = array_fill_keys($teams, 0);
        $scores = array_fill_keys($teams, 0);

        // Simulate 4 Swiss rounds
        $plan1 = $engine->generate($teams, ['swiss_rounds' => 4], 'SWISS-7');
        foreach ($plan1->matches as $m) {
            if ($m->isBye) {
                $byeCounts[$m->teamAId]++;
            } else {
                $played[$m->teamAId][$m->teamBId] = true;
                $played[$m->teamBId][$m->teamAId] = true;
                $scores[$m->teamAId]++;
            }
        }

        for ($r = 2; $r <= 4; $r++) {
            $ordered = $teams;
            usort($ordered, fn ($a, $b) => $scores[$b] <=> $scores[$a]);
            $sol = $engine->solveNextRoundPairings($ordered, $played, $byeCounts, $scores);

            $this->assertEmpty($sol['rematch_exceptions'], "Round {$r} should have zero rematches");
            $this->assertNotNull($sol['bye_team_id']);
            $this->assertSame(0, $byeCounts[$sol['bye_team_id']], 'BYE must rotate to a team without prior BYE');
            $byeCounts[$sol['bye_team_id']]++;

            foreach ($sol['pairs'] as [$a, $b]) {
                $this->assertEmpty($played[$a][$b] ?? false);
                $played[$a][$b] = true;
                $played[$b][$a] = true;
                $scores[$a]++;
            }
        }
    }

    private function assertAcyclic(array $matches, array $dependencies): void
    {
        $adj = [];
        $inDegree = [];
        foreach ($matches as $m) {
            $adj[$m->key] = [];
            $inDegree[$m->key] = 0;
        }
        foreach ($dependencies as $dep) {
            $adj[$dep->sourceMatchKey][] = $dep->targetMatchKey;
            $inDegree[$dep->targetMatchKey] = ($inDegree[$dep->targetMatchKey] ?? 0) + 1;
        }

        $queue = [];
        foreach ($inDegree as $k => $deg) {
            if ($deg === 0) {
                $queue[] = $k;
            }
        }

        $visited = 0;
        while ($queue !== []) {
            $curr = array_shift($queue);
            $visited++;
            foreach ($adj[$curr] ?? [] as $next) {
                $inDegree[$next]--;
                if ($inDegree[$next] === 0) {
                    $queue[] = $next;
                }
            }
        }

        $this->assertSame(count($matches), $visited, 'Bracket dependency graph must be acyclic');
    }
}
