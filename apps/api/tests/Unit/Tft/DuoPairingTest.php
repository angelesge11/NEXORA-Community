<?php

namespace Tests\Unit\Tft;

use App\Support\Tft\DuoPairing;
use PHPUnit\Framework\TestCase;

class DuoPairingTest extends TestCase
{
    public function test_an_even_pool_is_paired_completely(): void
    {
        $out = DuoPairing::pair(range(1, 8), 5);

        $this->assertCount(4, $out['pairs']);
        $this->assertNull($out['left_over']);
        $flat = array_merge(...$out['pairs']);
        sort($flat);
        $this->assertSame(range(1, 8), $flat);
    }

    public function test_an_odd_pool_leaves_exactly_one_player_out_never_a_trio(): void
    {
        $out = DuoPairing::pair(range(1, 7), 5);

        $this->assertCount(3, $out['pairs']);
        $this->assertNotNull($out['left_over']);
        $all = array_merge(...$out['pairs'], ...[[$out['left_over']]]);
        sort($all);
        $this->assertSame(range(1, 7), $all);
        foreach ($out['pairs'] as $pair) {
            $this->assertCount(2, $pair);
            $this->assertNotSame($pair[0], $pair[1]);
        }
    }

    public function test_pairing_is_repeatable_per_seed_and_varies_between_seeds(): void
    {
        $this->assertSame(DuoPairing::pair(range(1, 20), 3), DuoPairing::pair(range(1, 20), 3));
        $this->assertNotSame(DuoPairing::pair(range(1, 20), 3), DuoPairing::pair(range(1, 20), 4));
    }

    public function test_tiny_pools(): void
    {
        $this->assertSame(['pairs' => [], 'left_over' => null], DuoPairing::pair([], 1));
        $this->assertSame(['pairs' => [], 'left_over' => 9], DuoPairing::pair([9], 1));
        $this->assertCount(1, DuoPairing::pair([1, 2], 1)['pairs']);
    }
}
