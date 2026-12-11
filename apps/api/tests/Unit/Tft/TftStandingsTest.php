<?php

namespace Tests\Unit\Tft;

use App\Support\Tft\TftStandings;
use PHPUnit\Framework\TestCase;

class TftStandingsTest extends TestCase
{
    private const POINTS = [8, 7, 6, 5, 4, 3, 2, 1];

    /** @param array<int, ?int> $placements round number => placement (null = no result) */
    private function entrant(int $id, array $placements): array
    {
        $results = [];
        foreach ($placements as $round => $placement) {
            $results[$round] = ['placement' => $placement, 'points' => $placement === null ? 0 : self::POINTS[$placement - 1]];
        }

        return ['id' => $id, 'results' => $results];
    }

    private function order(array $ranked): array
    {
        return array_column($ranked, 'id');
    }

    public function test_more_points_wins(): void
    {
        $ranked = TftStandings::rank([$this->entrant(1, [1 => 3, 2 => 3]), $this->entrant(2, [1 => 1, 2 => 2]), $this->entrant(3, [1 => 8, 2 => 8])]);

        $this->assertSame([2, 1, 3], $this->order($ranked));
        $this->assertSame(15, $ranked[0]['points']);
        $this->assertSame([1, 2, 3], array_column($ranked, 'rank'));
    }

    public function test_equal_points_are_split_by_first_places(): void
    {
        // 9 points each: 8+1 (one win) against 5+4 (no win)
        $ranked = TftStandings::rank([$this->entrant(1, [1 => 4, 2 => 5]), $this->entrant(2, [1 => 1, 2 => 8])]);
        $this->assertSame([2, 1], $this->order($ranked));
    }

    public function test_then_by_second_places(): void
    {
        $ranked = TftStandings::rank([
            $this->entrant(1, [1 => 3, 2 => 3, 3 => 2]),   // 6+6+7 = 19, one second
            $this->entrant(2, [1 => 2, 2 => 4, 3 => 3]),   // 7+5+6 = 18
            $this->entrant(3, [1 => 4, 2 => 2, 3 => 2]),   // 5+7+7 = 19, two seconds
        ]);
        $this->assertSame([3, 1, 2], $this->order($ranked));
    }

    public function test_then_by_the_better_placement_in_the_latest_round(): void
    {
        // same points (13), no firsts, no seconds; entrant 2 did better in round 2
        $ranked = TftStandings::rank([$this->entrant(1, [1 => 3, 2 => 5]), $this->entrant(2, [1 => 5, 2 => 3])]);
        $this->assertSame([2, 1], $this->order($ranked));
        $this->assertSame([1, 2], array_column($ranked, 'rank'));
    }

    public function test_fully_tied_entrants_share_a_rank_and_the_next_rank_is_skipped(): void
    {
        $ranked = TftStandings::rank([
            $this->entrant(5, [1 => 1]),
            $this->entrant(3, [1 => 3]),
            $this->entrant(2, [1 => 3]),
            $this->entrant(9, [1 => 6]),
        ]);

        $this->assertSame([5, 2, 3, 9], $this->order($ranked), 'ties fall back to the lowest id for a stable order');
        $this->assertSame([1, 2, 2, 4], array_column($ranked, 'rank'));
    }

    public function test_entrants_without_results_rank_last_with_zero_points(): void
    {
        $ranked = TftStandings::rank([$this->entrant(1, []), $this->entrant(2, [1 => 8])]);
        $this->assertSame([2, 1], $this->order($ranked));
        $this->assertSame(0, $ranked[1]['points']);
        $this->assertNull($ranked[1]['latest_placement']);
    }

    public function test_no_shows_count_as_zero_and_never_as_a_win(): void
    {
        $ranked = TftStandings::rank([$this->entrant(1, [1 => null, 2 => 1]), $this->entrant(2, [1 => 1, 2 => null])]);
        // both 8 points and one win; latest round: entrant 1 placed 1st, entrant 2 had no placement
        $this->assertSame([1, 2], $this->order($ranked));
    }

    public function test_the_per_round_results_are_returned_for_display(): void
    {
        $ranked = TftStandings::rank([$this->entrant(1, [1 => 2, 2 => 1])]);
        $this->assertSame(['placement' => 2, 'points' => 7], $ranked[0]['results'][1]);
        $this->assertSame(1, $ranked[0]['firsts']);
        $this->assertSame(1, $ranked[0]['seconds']);
        $this->assertSame(1, $ranked[0]['latest_placement']);
    }

    public function test_an_empty_field_ranks_nobody(): void
    {
        $this->assertSame([], TftStandings::rank([]));
    }
}
