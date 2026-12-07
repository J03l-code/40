<?php

namespace App\Services\Tournament;

use App\Enums\TournamentFormat;

class FormatAdvisorService
{
    public function __construct(
        private readonly TournamentFormatService $formatService,
    ) {}

    /**
     * Recommend tournament formats tailored to teams, tables, decks, and organizer preference.
     *
     * @return list<array<string, mixed>>
     */
    public function recommend(
        int $teamCount,
        int $tablesCount,
        int $decksCount,
        int $availableMinutes,
        int $matchMinutes = 30,
        int $breakMinutes = 5,
        int $minDesiredGames = 1,
        string $priority = 'balanced', // 'speed' | 'balanced' | 'fairness'
    ): array {
        $candidates = [
            TournamentFormat::SingleElimination,
            TournamentFormat::Swiss,
            TournamentFormat::GroupStage,
            TournamentFormat::RoundRobin,
            TournamentFormat::DoubleElimination,
        ];

        $results = [];
        foreach ($candidates as $format) {
            if ($format === TournamentFormat::GroupStage && $teamCount < 6) {
                continue;
            }
            if ($format === TournamentFormat::DoubleElimination && $teamCount < 3) {
                continue;
            }

            $config = match ($format) {
                TournamentFormat::Swiss => [
                    'swiss_rounds' => min($teamCount - 1, max(2, min(5, (int) ceil(log(max(2, $teamCount), 2))))),
                ],
                TournamentFormat::GroupStage => [
                    'group_count' => $teamCount >= 12 ? 4 : 2,
                    'qualifiers_per_group' => 2,
                ],
                default => [],
            };

            $estimate = $this->formatService->estimateSchedule(
                $format,
                $teamCount,
                $tablesCount,
                $decksCount,
                $matchMinutes,
                $breakMinutes,
                $config,
            );

            $fitsTime = $availableMinutes <= 0 || $estimate['estimated_minutes'] <= $availableMinutes;
            $guaranteedGames = match ($format) {
                TournamentFormat::SingleElimination => 1,
                TournamentFormat::DoubleElimination => 2,
                TournamentFormat::Swiss => (int) ($config['swiss_rounds'] ?? 3),
                TournamentFormat::RoundRobin => $teamCount - 1,
                TournamentFormat::GroupStage => max(2, intdiv($teamCount, max(1, (int) ($estimate['group_count'] ?? 2))) - 1),
                default => 1,
            };

            $score = 50;
            if ($fitsTime) {
                $score += 25;
            } else {
                $score -= 20;
            }
            if ($guaranteedGames >= $minDesiredGames) {
                $score += 20;
            }
            if ($priority === 'speed') {
                $score += max(0, 30 - (int) ($estimate['estimated_waves'] * 2));
            } elseif ($priority === 'fairness') {
                $score += min(35, $guaranteedGames * 6);
            } else {
                if ($format === TournamentFormat::Swiss || $format === TournamentFormat::GroupStage) {
                    $score += 15;
                }
            }

            $reason = match ($format) {
                TournamentFormat::SingleElimination => "Campeonato rápido ({$estimate['effective_matches']} partidas efectivas). Ideal si buscas terminar en poco tiempo.",
                TournamentFormat::RoundRobin => "Máxima participación: todas las parejas juegan entre sí ({$estimate['effective_matches']} partidas en total).",
                TournamentFormat::Swiss => "Equilibrio entre participación ({$config['swiss_rounds']} rondas garantizadas para todos) y duración controlada.",
                TournamentFormat::GroupStage => "Combina fase de grupos ({$estimate['group_count']} grupos) con eliminación directa para definir al campeón.",
                TournamentFormat::DoubleElimination => "Segunda oportunidad garantizada: ninguna pareja sale tras una sola derrota ({$estimate['effective_matches']} partidas base).",
                default => '',
            };

            $results[] = [
                'format' => $format->value,
                'label' => $format->label(),
                'score' => $score,
                'fits_time' => $fitsTime,
                'guaranteed_games' => $guaranteedGames,
                'recommended_config' => $config,
                'reason' => $reason,
                'estimate' => $estimate,
            ];
        }

        usort($results, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return $results;
    }
}
