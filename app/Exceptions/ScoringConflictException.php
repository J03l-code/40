<?php

namespace App\Exceptions;

use RuntimeException;

class ScoringConflictException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $serverState
     */
    public function __construct(
        string $message,
        public readonly array $serverState = [],
    ) {
        parent::__construct($message, 409);
    }
}
