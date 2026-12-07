<?php

namespace App\Services\Tournament\Engines;

use App\Enums\TournamentFormat;
use App\Services\Tournament\DTO\BracketPlan;

interface TournamentFormatEngineInterface
{
    public function format(): TournamentFormat;

    /**
     * Calculate structural metadata, pros/cons, and estimates without persisting.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function describe(int $teamCount, array $config = []): array;

    /**
     * Generate a reproducible mathematical tournament plan from a list of team IDs.
     *
     * @param  list<int>  $teamIds
     * @param  array<string, mixed>  $config
     */
    public function generate(array $teamIds, array $config = [], ?string $seed = null): BracketPlan;
}
