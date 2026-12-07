<?php

namespace App\Services\Tournament\DTO;

use App\Enums\TournamentFormat;

class BracketPlan
{
    /**
     * @param  list<int>  $seededTeamIds
     * @param  list<PlannedStage>  $stages
     * @param  list<PlannedGroup>  $groups
     * @param  list<PlannedRound>  $rounds
     * @param  list<PlannedMatch>  $matches
     * @param  list<PlannedDependency>  $dependencies
     * @param  array<string, mixed>  $summary
     */
    public function __construct(
        public readonly TournamentFormat $format,
        public readonly string $seed,
        public readonly array $seededTeamIds,
        public readonly array $stages,
        public readonly array $groups,
        public readonly array $rounds,
        public readonly array $matches,
        public readonly array $dependencies,
        public readonly array $summary = [],
    ) {}
}
