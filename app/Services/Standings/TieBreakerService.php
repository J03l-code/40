<?php

namespace App\Services\Standings;

use App\Enums\MatchStatus;
use App\Models\TournamentMatch;
use Illuminate\Support\Collection;

class TieBreakerService
{
    /**
     * Sort standing rows consistently (even for 3+ tied teams) using configured criteria.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  Collection<int, TournamentMatch>  $completedMatches
     * @param  list<string>  $criteria
     * @return list<array<string, mixed>>
     */
    public function sortRows(array $rows, Collection $completedMatches, array $criteria, bool $useNormalizedWinPct = false): array
    {
        if (count($rows) <= 1) {
            return array_values($rows);
        }

        // Primary sort key first (win_percentage when unequal group sizes, else wins)
        $effectiveCriteria = $useNormalizedWinPct
            ? array_values(array_unique(array_merge(['win_percentage'], $criteria)))
            : $criteria;

        return $this->sortGroup($rows, $completedMatches, $effectiveCriteria);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  Collection<int, TournamentMatch>  $completedMatches
     * @param  list<string>  $criteria
     * @return list<array<string, mixed>>
     */
    private function sortGroup(array $rows, Collection $completedMatches, array $criteria): array
    {
        if (count($rows) <= 1 || $criteria === []) {
            usort($rows, fn (array $a, array $b): int => ($a['seed'] ?? $a['team_id']) <=> ($b['seed'] ?? $b['team_id']));

            return $rows;
        }

        $criterion = $criteria[0];
        $remainingCriteria = array_slice($criteria, 1);

        // Compute metric for each row in this subset
        $scored = [];
        $tiedIds = array_column($rows, 'team_id');

        if ($criterion === 'head_to_head') {
            $h2h = $this->computeMiniLeagueWins($tiedIds, $completedMatches);
            foreach ($rows as $row) {
                $row['_metric'] = $h2h[$row['team_id']] ?? 0;
                $scored[] = $row;
            }
        } else {
            foreach ($rows as $row) {
                $row['_metric'] = $this->extractMetric($row, $criterion);
                $scored[] = $row;
            }
        }

        // Group by metric descending
        usort($scored, fn (array $a, array $b): int => $b['_metric'] <=> $a['_metric']);

        $result = [];
        $buckets = [];
        foreach ($scored as $row) {
            $key = (string) $row['_metric'];
            $buckets[$key][] = $row;
        }

        foreach ($buckets as $bucket) {
            if (count($bucket) > 1) {
                foreach ($this->sortGroup($bucket, $completedMatches, $remainingCriteria) as $sortedRow) {
                    unset($sortedRow['_metric']);
                    $result[] = $sortedRow;
                }
            } else {
                $single = $bucket[0];
                unset($single['_metric']);
                $result[] = $single;
            }
        }

        return $result;
    }

    /**
     * @param  list<int>  $teamIds
     * @param  Collection<int, TournamentMatch>  $completedMatches
     * @return array<int, int>
     */
    private function computeMiniLeagueWins(array $teamIds, Collection $completedMatches): array
    {
        $set = array_flip($teamIds);
        $wins = array_fill_keys($teamIds, 0);

        foreach ($completedMatches as $match) {
            if ($match->is_bye || $match->status !== MatchStatus::Completed || $match->winner_team_id === null) {
                continue;
            }
            if (isset($set[$match->team_a_id]) && isset($set[$match->team_b_id])) {
                $wins[$match->winner_team_id] = ($wins[$match->winner_team_id] ?? 0) + 1;
            }
        }

        return $wins;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function extractMetric(array $row, string $criterion): float|int
    {
        return match ($criterion) {
            'wins' => (int) ($row['won'] ?? 0),
            'win_percentage' => (float) ($row['win_percentage'] ?? 0.0),
            'chica_diff' => (int) ($row['chicas_won'] ?? 0) - (int) ($row['chicas_lost'] ?? 0),
            'point_diff' => (int) ($row['points_diff'] ?? 0),
            'points_for' => (int) ($row['points_for'] ?? 0),
            'buchholz' => (float) ($row['buchholz'] ?? 0.0),
            'sonneborn_berger' => (float) ($row['sonneborn_berger'] ?? 0.0),
            default => 0,
        };
    }
}
