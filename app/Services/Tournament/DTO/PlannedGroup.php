<?php

namespace App\Services\Tournament\DTO;

class PlannedGroup
{
    /**
     * @param  list<int>  $teamIds
     */
    public function __construct(
        public readonly string $stageCode,
        public readonly string $code,
        public readonly string $name,
        public readonly int $sequence,
        public readonly array $teamIds,
    ) {}
}
