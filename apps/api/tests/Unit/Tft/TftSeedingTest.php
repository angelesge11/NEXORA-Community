<?php

namespace Tests\Unit\Tft;

use App\Support\Tft\TftSeeding;
use PHPUnit\Framework\TestCase;

class TftSeedingTest extends TestCase
{
    public function test_lobby_sizes_are_balanced_and_never_exceed_the_maximum(): void
    {
        $expected = [
            0 => [], 1 => [1], 7 => [7], 8 => [8], 9 => [5, 4], 12 => [6, 6], 15 => [8, 7], 16 => [8, 8],
            17 => [6, 6, 5], 23 => [8, 8, 7], 24 => [8, 8, 8], 25 => [7, 6, 6, 6],
        ];
        foreach ($expected as $count => $sizes) {
            $this->assertSame($sizes, TftSeeding::sizes($count, 8), "{$count} players");
        }
        foreach (range(1, 60) as $n) {
            $sizes = TftSeeding::sizes($n, 8);
            $this->assertSame($n, array_sum($sizes));
            $this->assertLessThanOrEqual(8, max($sizes));
            $this->assertLessThanOrEqual(1, max($sizes) - min($sizes), "{$n} players: sizes differ by at most one");
        }
        $this->assertSame([4, 4], TftSeeding::sizes(8, 4));
        $this->assertSame([3, 3, 3], TftSeeding::sizes(9, 4)); // Double Up: 9 duos -> 3 lobbies of 3
    }

    public function test_random_lobbies_use_everyone_exactly_once(): void
    {
        $ids = range(101, 120);
        $lobbies = TftSeeding::random($ids, 8, 42);

        $this->assertSame([7, 7, 6], array_map('count', $lobbies));
        $flat = array_merge(...$lobbies);
        sort($flat);
        $this->assertSame($ids, $flat);
    }

    public function test_random_lobbies_are_repeatable_per_seed_and_differ_between_seeds(): void
    {
        $ids = range(1, 24);
        $this->assertSame(TftSeeding::random($ids, 8, 7), TftSeeding::random($ids, 8, 7));
        $this->assertNotSame(TftSeeding::random($ids, 8, 7), TftSeeding::random($ids, 8, 8));
        $this->assertNotSame(array_chunk($ids, 8), TftSeeding::random($ids, 8, 7), 'the order is actually shuffled');
    }

    public function test_random_with_nobody_gives_no_lobbies(): void
    {
        $this->assertSame([], TftSeeding::random([], 8, 1));
    }

    public function test_snake_seeding_spreads_strong_and_weak_players(): void
    {
        $this->assertSame([[1, 4, 5, 8], [2, 3, 6, 7]], TftSeeding::snake(range(1, 8), 4));

        $this->assertSame(
            [[1, 6, 7, 12, 13], [2, 5, 8, 11, 14, 17], [3, 4, 9, 10, 15, 16]],
            TftSeeding::snake(range(1, 17), 8),
            '17 players in three lobbies'
        );
    }

    public function test_snake_seeding_keeps_lobbies_balanced_and_complete(): void
    {
        foreach ([2, 7, 8, 9, 15, 16, 17, 31, 40] as $n) {
            $lobbies = TftSeeding::snake(range(1, $n), 8);
            $flat = array_merge(...$lobbies);
            sort($flat);
            $this->assertSame(range(1, $n), $flat, "{$n}: everyone placed once");
            $sizes = array_map('count', $lobbies);
            $this->assertLessThanOrEqual(8, max($sizes));
            $this->assertLessThanOrEqual(1, max($sizes) - min($sizes), "{$n}: balanced");
        }
        $this->assertSame([], TftSeeding::snake([], 8));
        $this->assertSame([[5]], TftSeeding::snake([5], 8));
    }

    public function test_undersized_lobbies_are_reported_by_number(): void
    {
        $this->assertSame([2], TftSeeding::undersized([range(1, 8), range(1, 5)], 6));
        $this->assertSame([], TftSeeding::undersized([range(1, 8), range(1, 8)], 6));
        $this->assertSame([1, 2], TftSeeding::undersized(TftSeeding::random(range(1, 9), 8, 1), 6)); // 9 players cannot avoid it
        $this->assertSame([2], TftSeeding::undersized([[1, 2, 3, 4], [1, 2]], 3));
    }
}
