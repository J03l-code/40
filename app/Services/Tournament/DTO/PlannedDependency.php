<?php

namespace App\Services\Tournament\DTO;

class PlannedDependency
{
    public function __construct(
        public readonly string $sourceMatchKey,
        public readonly string $targetMatchKey,
        public readonly string $outcomeType, // 'winner' | 'loser'
        public readonly string $targetSlot, // 'team_a' | 'team_b'
    ) {}
}
