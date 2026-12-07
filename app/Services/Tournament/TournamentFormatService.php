<?php

namespace App\Services\Tournament;

use App\Enums\TournamentFormat;
use App\Services\Tournament\Engines\DoubleEliminationEngine;
use App\Services\Tournament\Engines\GroupStageEngine;
use App\Services\Tournament\Engines\RoundRobinEngine;
use App\Services\Tournament\Engines\SingleEliminationEngine;
use App\Services\Tournament\Engines\SwissTournamentEngine;
use App\Services\Tournament\Engines\TournamentFormatEngineInterface;

class TournamentFormatService
{
    public function resolveEngine(TournamentFormat $format): TournamentFormatEngineInterface
    {
        return match ($format) {
            TournamentFormat::SingleElimination => new SingleEliminationEngine,
            TournamentFormat::RoundRobin => new RoundRobinEngine,
            TournamentFormat::Swiss => new SwissTournamentEngine,
            TournamentFormat::GroupStage => new GroupStageEngine,
            TournamentFormat::DoubleElimination => new DoubleEliminationEngine,
            TournamentFormat::Custom => new GroupStageEngine,
        };
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function estimateSchedule(
        TournamentFormat $format,
        int $teamCount,
        int $tablesCount,
        int $decksCount,
        int $matchMinutes,
        int $breakMinutes,
        array $config = [],
    ): array {
        $engine = $this->resolveEngine($format);
        $meta = $engine->describe($teamCount, $config);

        $effectiveSlots = max(1, min($tablesCount, $decksCount));
        $effectiveMatches = (int) ($meta['effective_matches'] ?? 0);
        $roundsCount = max(1, (int) ($meta['rounds_count'] ?? 1));

        // Dependency-aware round-by-round wave calculation:
        // Matches within the same round cannot exceed floor(teamCount/2) nor effectiveSlots.
        $maxMatchesPerWave = min($effectiveSlots, max(1, intdiv($teamCount, 2)));

        $waves = match ($format) {
            TournamentFormat::RoundRobin => $roundsCount * max(1, (int) ceil(intdiv($teamCount, 2) / $effectiveSlots)),
            TournamentFormat::Swiss => $roundsCount * max(1, (int) ceil(intdiv($teamCount, 2) / $effectiveSlots)),
            default => max($roundsCount, (int) ceil($effectiveMatches / $maxMatchesPerWave)),
        };

        $slotDuration = max(5, $matchMinutes) + max(0, $breakMinutes);
        $estimatedMinutes = $waves * $slotDuration;

        return array_merge($meta, [
            'effective_simultaneous_slots' => $effectiveSlots,
            'estimated_waves' => $waves,
            'estimated_minutes' => $estimatedMinutes,
            'estimated_hours' => round($estimatedMinutes / 60, 1),
            'is_approximate' => true,
        ]);
    }
}
