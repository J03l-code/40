<?php

namespace App\Services\Standings;

use App\Enums\MatchStatus;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Models\TournamentMatch;
use App\Models\TournamentStage;
use App\Models\TournamentStanding;
use Illuminate\Support\Facades\DB;

class StandingsService
{
    public function __construct(
        private readonly TieBreakerService $tieBreaker,
    ) {}

    public function recalculateForTournament(Tournament $tournament): void
    {
        $rule = $tournament->activeRule;
        $criteria = $rule?->tiebreakers ?? config('b40.default_rules.tiebreakers');

        $stages = $tournament->stages()->with('groups.members')->orderBy('sequence')->get();
        if ($stages->isEmpty()) {
            return;
        }

        foreach ($stages as $stage) {
            if ($stage->groups->isNotEmpty()) {
                foreach ($stage->groups as $group) {
                    $teamIds = $group->members->pluck('team_id')->all();
                    $this->recalculateScope($tournament, $stage, $group, $teamIds, $criteria);
                }
            } else {
                $teamIds = Team::query()
                    ->where('tournament_id', $tournament->id)
                    ->orderBy('draw_seed_order')
                    ->orderBy('id')
                    ->pluck('id')
                    ->all();
                $this->recalculateScope($tournament, $stage, null, $teamIds, $criteria);
            }
        }
    }

    /**
     * @param  list<int>  $teamIds
     * @param  list<string>  $criteria
     */
    private function recalculateScope(
        Tournament $tournament,
        TournamentStage $stage,
        ?TournamentGroup $group,
        array $teamIds,
        array $criteria,
    ): void {
        if ($teamIds === []) {
            return;
        }

        $matchQuery = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->where('stage_id', $stage->id);

        if ($group !== null) {
            $matchQuery->where('group_id', $group->id);
        }

        $allMatches = $matchQuery->get();
        $completedMatches = $allMatches->where('status', MatchStatus::Completed)->where('is_bye', false);

        /** @var array<int, array<string, mixed>> $stats */
        $stats = [];
        $seedMap = Team::query()
            ->where('tournament_id', $tournament->id)
            ->whereIn('id', $teamIds)
            ->pluck('draw_seed_order', 'id')
            ->all();

        foreach ($teamIds as $tid) {
            $stats[$tid] = [
                'team_id' => $tid,
                'seed' => $seedMap[$tid] ?? $tid,
                'played' => 0,
                'won' => 0,
                'lost' => 0,
                'byes' => 0,
                'chicas_won' => 0,
                'chicas_lost' => 0,
                'points_for' => 0,
                'points_against' => 0,
                'points_diff' => 0,
                'win_percentage' => 0.0,
                'buchholz' => 0.0,
                'sonneborn_berger' => 0.0,
                'opponents' => [],
                'defeated_opponents' => [],
            ];
        }

        // Count real completed matches ONLY (never BYEs as played/points!)
        foreach ($allMatches as $m) {
            if ($m->is_bye && $m->status === MatchStatus::Bye && $m->team_a_id !== null && isset($stats[$m->team_a_id])) {
                $stats[$m->team_a_id]['byes']++;

                continue;
            }

            if ($m->status !== MatchStatus::Completed || $m->is_bye) {
                continue;
            }

            $a = $m->team_a_id;
            $b = $m->team_b_id;
            if (! isset($stats[$a]) || ! isset($stats[$b])) {
                continue;
            }

            $stats[$a]['played']++;
            $stats[$b]['played']++;
            $stats[$a]['chicas_won'] += $m->team_a_chicas;
            $stats[$a]['chicas_lost'] += $m->team_b_chicas;
            $stats[$b]['chicas_won'] += $m->team_b_chicas;
            $stats[$b]['chicas_lost'] += $m->team_a_chicas;
            $stats[$a]['points_for'] += $m->team_a_total_points;
            $stats[$a]['points_against'] += $m->team_b_total_points;
            $stats[$b]['points_for'] += $m->team_b_total_points;
            $stats[$b]['points_against'] += $m->team_a_total_points;
            $stats[$a]['opponents'][] = $b;
            $stats[$b]['opponents'][] = $a;

            if ($m->winner_team_id === $a) {
                $stats[$a]['won']++;
                $stats[$b]['lost']++;
                $stats[$a]['defeated_opponents'][] = $b;
            } elseif ($m->winner_team_id === $b) {
                $stats[$b]['won']++;
                $stats[$a]['lost']++;
                $stats[$b]['defeated_opponents'][] = $a;
            }
        }

        // Compute derived diffs, win%, Buchholz, Sonneborn-Berger
        foreach ($stats as $tid => &$row) {
            $row['points_diff'] = $row['points_for'] - $row['points_against'];
            $row['win_percentage'] = $row['played'] > 0 ? round($row['won'] / $row['played'], 4) : 0.0;
        }
        unset($row);

        foreach ($stats as $tid => &$row) {
            $buchholz = 0.0;
            foreach ($row['opponents'] as $oppId) {
                $buchholz += $stats[$oppId]['won'] ?? 0;
            }
            $sb = 0.0;
            foreach ($row['defeated_opponents'] as $oppId) {
                $sb += $stats[$oppId]['won'] ?? 0;
            }
            $row['buchholz'] = $buchholz;
            $row['sonneborn_berger'] = $sb;
        }
        unset($row);

        $sorted = $this->tieBreaker->sortRows(array_values($stats), $completedMatches, $criteria);

        DB::transaction(function () use ($tournament, $stage, $group, $sorted): void {
            foreach ($sorted as $idx => $row) {
                TournamentStanding::query()->updateOrCreate(
                    [
                        'stage_id' => $stage->id,
                        'group_id' => $group?->id,
                        'team_id' => $row['team_id'],
                    ],
                    [
                        'tournament_id' => $tournament->id,
                        'position' => $idx + 1,
                        'played' => $row['played'],
                        'won' => $row['won'],
                        'lost' => $row['lost'],
                        'byes' => $row['byes'],
                        'chicas_won' => $row['chicas_won'],
                        'chicas_lost' => $row['chicas_lost'],
                        'points_for' => $row['points_for'],
                        'points_against' => $row['points_against'],
                        'points_diff' => $row['points_diff'],
                        'win_percentage' => $row['win_percentage'],
                        'buchholz' => $row['buchholz'],
                        'sonneborn_berger' => $row['sonneborn_berger'],
                    ],
                );
            }
        });
    }

    /**
     * Normalized ranking across unequal group sizes (for best runners-up / best thirds).
     *
     * @param  list<int>  $groupIds
     * @return list<TournamentStanding>
     */
    public function normalizedCrossGroupRanking(Tournament $tournament, array $groupIds, int $targetGroupRank): array
    {
        $rows = TournamentStanding::query()
            ->with('team')
            ->where('tournament_id', $tournament->id)
            ->whereIn('group_id', $groupIds)
            ->where('position', $targetGroupRank)
            ->get();

        return $rows->sort(function (TournamentStanding $a, TournamentStanding $b): int {
            $cmp = $b->win_percentage <=> $a->win_percentage;
            if ($cmp !== 0) {
                return $cmp;
            }
            $avgDiffA = $a->played > 0 ? ($a->points_diff / $a->played) : 0.0;
            $avgDiffB = $b->played > 0 ? ($b->points_diff / $b->played) : 0.0;
            $cmp = $avgDiffB <=> $avgDiffA;
            if ($cmp !== 0) {
                return $cmp;
            }

            $avgChicaA = $a->played > 0 ? (($a->chicas_won - $a->chicas_lost) / $a->played) : 0.0;
            $avgChicaB = $b->played > 0 ? (($b->chicas_won - $b->chicas_lost) / $b->played) : 0.0;

            return $avgChicaB <=> $avgChicaA;
        })->values()->all();
    }
}
