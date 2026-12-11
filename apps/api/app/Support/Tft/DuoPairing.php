<?php

namespace App\Support\Tft;

use Random\Engine\Mt19937;
use Random\Randomizer;

final class DuoPairing
{
    /**
     * Random pairs from a pool of player ids. With an odd pool one player is left over (never a trio).
     *
     * @param list<int> $ids
     *
     * @return array{pairs: list<array{int, int}>, left_over: ?int}
     */
    public static function pair(array $ids, int $seed): array
    {
        $shuffled = (new Randomizer(new Mt19937($seed)))->shuffleArray(array_values($ids));
        $pairs = [];
        for ($i = 0; $i + 1 < count($shuffled); $i += 2) {
            $pairs[] = [$shuffled[$i], $shuffled[$i + 1]];
        }

        return ['pairs' => $pairs, 'left_over' => count($shuffled) % 2 === 1 ? $shuffled[count($shuffled) - 1] : null];
    }
}
