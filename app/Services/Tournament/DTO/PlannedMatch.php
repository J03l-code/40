<?php

namespace App\Services\Tournament\DTO;

class PlannedMatch
{
    public function __construct(
        public readonly string $key,
        public readonly string $stageCode,
        public readonly string $roundKey,
        public readonly ?string $groupCode,
        public readonly int $matchNumber,
        public readonly int $bracketPosition,
        public readonly string $bracketSide,
        public ?int $teamAId,
        public ?int $teamBId,
        public bool $isBye = false,
        public ?int $winnerTeamId = null,
        public bool $isLocked = false,
        public string $phaseKey = 'default',
        public ?string $notes = null,
    ) {}
}
