<?php

namespace App\Services\Tournament\DTO;

class PlannedRound
{
    public function __construct(
        public readonly string $key,
        public readonly string $stageCode,
        public readonly ?string $groupCode,
        public readonly int $roundNumber,
        public readonly string $name,
        public readonly string $bracketSide = 'main',
    ) {}
}
