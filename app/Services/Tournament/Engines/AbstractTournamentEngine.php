<?php

namespace App\Services\Tournament\Engines;

use InvalidArgumentException;
use Random\Engine\Mt19937;
use Random\Randomizer;

abstract class AbstractTournamentEngine implements TournamentFormatEngineInterface
{
    /**
     * @param  list<int>  $teamIds
     * @return list<int>
     */
    protected function validateAndSeedTeams(array $teamIds, ?string $seed = null): array
    {
        $unique = array_values(array_unique(array_map('intval', $teamIds)));
        $count = count($unique);

        if ($count < 2) {
            throw new InvalidArgumentException('Se requieren al menos 2 parejas para generar un torneo.');
        }

        if ($count !== count($teamIds)) {
            throw new InvalidArgumentException('Existen identificadores de parejas duplicados.');
        }

        $maxTeams = (function_exists('app') && app()->bound('config'))
            ? (int) config('b40.limits.max_teams', 256)
            : 256;
        if ($count > $maxTeams) {
            throw new InvalidArgumentException("El máximo permitido en esta instancia es de {$maxTeams} parejas.");
        }

        $resolvedSeed = $this->resolveSeed($seed);
        $seedInt = crc32($resolvedSeed);
        $randomizer = new Randomizer(new Mt19937($seedInt));

        return $randomizer->shuffleArray($unique);
    }

    protected function resolveSeed(?string $seed = null): string
    {
        if ($seed !== null && trim($seed) !== '') {
            return trim($seed);
        }

        return 'J40-'.bin2hex(random_bytes(8));
    }

    /**
     * Build standard balanced bracket seed order of power-of-2 size B.
     * Example B=8 -> [1, 8, 4, 5, 2, 7, 3, 6].
     *
     * @return list<int>
     */
    protected function standardBracketOrder(int $bracketSize): array
    {
        $order = [1];
        $currentSize = 1;

        while ($currentSize < $bracketSize) {
            $nextSize = $currentSize * 2;
            $nextOrder = [];
            foreach ($order as $seed) {
                $nextOrder[] = $seed;
                $nextOrder[] = $nextSize + 1 - $seed;
            }
            $order = $nextOrder;
            $currentSize = $nextSize;
        }

        return $order;
    }

    protected function nextPowerOfTwo(int $n): int
    {
        $power = 1;
        while ($power < $n) {
            $power *= 2;
        }

        return $power;
    }

    protected function eliminationRoundName(int $roundIndex, int $totalRounds, int $slotsInRound, bool $hasByesInRound): string
    {
        $fromEnd = $totalRounds - $roundIndex;

        if ($fromEnd === 0) {
            return 'Final';
        }
        if ($fromEnd === 1) {
            return 'Semifinal';
        }
        if ($fromEnd === 2) {
            return $hasByesInRound && $roundIndex === 1 ? 'Preliminares / Cuartos' : 'Cuartos de Final';
        }
        if ($fromEnd === 3) {
            return $hasByesInRound && $roundIndex === 1 ? 'Preliminares / Octavos' : 'Octavos de Final';
        }
        if ($fromEnd === 4) {
            return 'Dieciseisavos de Final';
        }

        return $roundIndex === 1 && $hasByesInRound
            ? 'Ronda Preliminar'
            : "Ronda {$roundIndex}";
    }

    protected function eliminationPhaseKey(int $roundIndex, int $totalRounds): string
    {
        $fromEnd = $totalRounds - $roundIndex;

        return match ($fromEnd) {
            0 => 'final',
            1 => 'semifinal',
            2 => 'quarterfinal',
            default => 'preliminary',
        };
    }
}
