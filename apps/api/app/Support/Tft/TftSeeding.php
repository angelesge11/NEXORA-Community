<?php

namespace App\Support\Tft;

use Random\Engine\Mt19937;
use Random\Randomizer;

/** Splits entrants into lobbies. Framework-free; randomness comes from an explicit seed so it is testable. */
final class TftSeeding
{
    /**
     * Balanced lobby sizes: as few lobbies as possible (never above $max), sizes differing by at most one.
     * 16 -> [8, 8]; 17 -> [6, 6, 5]; 9 -> [5, 4].
     *
     * @return list<int>
     */
    public static function sizes(int $count, int $max): array
    {
        if ($count < 1) {
            return [];
        }

        $lobbies = (int) ceil($count / $max);
        $base = intdiv($count, $lobbies);
        $extra = $count % $lobbies;

        return array_map(fn (int $i) => $base + ($i < $extra ? 1 : 0), range(0, $lobbies - 1));
    }

    /**
     * Round 1: shuffle, then deal into balanced lobbies.
     *
     * @param list<int> $ids
     *
     * @return list<list<int>>
     */
    public static function random(array $ids, int $max, int $seed): array
    {
        $shuffled = (new Randomizer(new Mt19937($seed)))->shuffleArray(array_values($ids));
        $lobbies = [];
        $offset = 0;

        foreach (self::sizes(count($shuffled), $max) as $size) {
            $lobbies[] = array_slice($shuffled, $offset, $size);
            $offset += $size;
        }

        return $lobbies;
    }

    /**
     * Later rounds: deal the standings in snake order so every lobby gets a similar spread of strong and weak players.
     * With 2 lobbies and ranks 1..8: lobby 1 gets 1,4,5,8 and lobby 2 gets 2,3,6,7.
     *
     * @param list<int> $ranked best first
     *
     * @return list<list<int>>
     */
    public static function snake(array $ranked, int $max): array
    {
        $ranked = array_values($ranked);
        $count = (int) ceil(count($ranked) / $max);
        if ($count < 1) {
            return [];
        }

        $lobbies = array_fill(0, $count, []);
        foreach ($ranked as $i => $id) {
            $row = intdiv($i, $count);
            $pos = $i % $count;
            $lobbies[$row % 2 === 0 ? $pos : $count - 1 - $pos][] = $id;
        }

        return $lobbies;
    }

    /**
     * Numbers (1-based) of the lobbies smaller than $min, so the organizer can be warned.
     *
     * @param list<list<int>> $lobbies
     *
     * @return list<int>
     */
    public static function undersized(array $lobbies, int $min): array
    {
        $small = [];
        foreach ($lobbies as $i => $lobby) {
            if (count($lobby) < $min) {
                $small[] = $i + 1;
            }
        }

        return $small;
    }
}
