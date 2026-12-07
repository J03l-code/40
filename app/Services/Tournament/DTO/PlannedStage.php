<?php

namespace App\Services\Tournament\DTO;

class PlannedStage
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $stageType,
        public readonly int $sequence,
        public readonly array $config = [],
    ) {}
}
