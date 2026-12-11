<?php

namespace Tests\Unit\Tft;

use App\Support\RuleViolation;
use App\Support\Tft\TftScoring;
use PHPUnit\Framework\TestCase;

class TftScoringTest extends TestCase
{
    private const POINTS = [8, 7, 6, 5, 4, 3, 2, 1];

    private function refusal(callable $fn): RuleViolation
    {
        try {
            $fn();
        } catch (RuleViolation $e) {
            return $e;
        }
        $this->fail('Expected a RuleViolation');
    }

    private function placed(int $id, int $placement): array
    {
        return ['participant_id' => $id, 'outcome' => 'placed', 'placement' => $placement];
    }

    public function test_a_full_lobby_is_scored_from_the_points_table(): void
    {
        $ids = [11, 12, 13, 14, 15, 16, 17, 18];
        $submitted = [];
        foreach ($ids as $i => $id) {
            $submitted[] = $this->placed($id, 8 - $i); // 11 finished last, 18 won
        }

        $out = TftScoring::resolve($ids, $submitted, self::POINTS);

        $this->assertSame(['outcome' => 'placed', 'placement' => 8, 'points' => 1], $out[11]);
        $this->assertSame(['outcome' => 'placed', 'placement' => 1, 'points' => 8], $out[18]);
        $this->assertSame(36, array_sum(array_column($out, 'points')));
    }

    public function test_no_shows_and_disqualifications_score_zero_and_have_no_placement(): void
    {
        $out = TftScoring::resolve([1, 2, 3], [
            $this->placed(1, 1),
            ['participant_id' => 2, 'outcome' => 'no_show'],
            ['participant_id' => 3, 'outcome' => 'disqualified', 'placement' => null],
        ], self::POINTS);

        $this->assertSame(8, $out[1]['points']);
        $this->assertSame(['outcome' => 'no_show', 'placement' => null, 'points' => 0], $out[2]);
        $this->assertSame(['outcome' => 'disqualified', 'placement' => null, 'points' => 0], $out[3]);
    }

    public function test_placements_do_not_have_to_be_contiguous(): void
    {
        $out = TftScoring::resolve([1, 2, 3], [$this->placed(1, 1), $this->placed(2, 3), ['participant_id' => 3, 'outcome' => 'no_show']], self::POINTS);
        $this->assertSame(6, $out[2]['points']);
    }

    public function test_a_small_lobby_limits_the_placements_to_its_size(): void
    {
        $ids = [1, 2, 3, 4, 5, 6];
        $ok = array_map(fn ($id) => $this->placed($id, $id), $ids);
        $this->assertSame(3, TftScoring::resolve($ids, $ok, self::POINTS)[6]['points']); // 6th place = 3 points

        $bad = $ok;
        $bad[5] = $this->placed(6, 7); // 7th place in a six-player lobby
        $this->assertSame(422, $this->refusal(fn () => TftScoring::resolve($ids, $bad, self::POINTS))->status);
    }

    public function test_double_up_uses_four_placements(): void
    {
        $out = TftScoring::resolve([1, 2, 3, 4], [$this->placed(1, 4), $this->placed(2, 3), $this->placed(3, 2), $this->placed(4, 1)], [4, 3, 2, 1]);
        $this->assertSame(4, $out[4]['points']);
        $this->assertSame(1, $out[1]['points']);
    }

    public function test_bad_submissions_are_refused(): void
    {
        $ids = [1, 2];
        $cases = [
            'duplicate placement' => [$this->placed(1, 1), $this->placed(2, 1)],
            'placement zero' => [$this->placed(1, 0), $this->placed(2, 2)],
            'placement too high' => [$this->placed(1, 1), $this->placed(2, 3)],
            'placed without a placement' => [['participant_id' => 1, 'outcome' => 'placed'], $this->placed(2, 2)],
            'no-show with a placement' => [['participant_id' => 1, 'outcome' => 'no_show', 'placement' => 2], $this->placed(2, 1)],
            'unknown outcome' => [['participant_id' => 1, 'outcome' => 'won'], $this->placed(2, 2)],
            'someone from another lobby' => [$this->placed(1, 1), $this->placed(99, 2)],
            'same player twice' => [$this->placed(1, 1), $this->placed(1, 2)],
            'missing player' => [$this->placed(1, 1)],
            'text id' => [['participant_id' => '1', 'outcome' => 'placed', 'placement' => 1], $this->placed(2, 2)],
            'placement as text' => [['participant_id' => 1, 'outcome' => 'placed', 'placement' => '1'], $this->placed(2, 2)],
            'nobody' => [],
        ];

        foreach ($cases as $name => $submitted) {
            $this->assertSame(422, $this->refusal(fn () => TftScoring::resolve($ids, $submitted, self::POINTS))->status, $name);
        }
    }

    public function test_custom_points_are_honoured(): void
    {
        $out = TftScoring::resolve([1, 2], [$this->placed(1, 1), $this->placed(2, 2)], [10, 3, 2, 1, 1, 1, 1, 0]);
        $this->assertSame(10, $out[1]['points']);
        $this->assertSame(3, $out[2]['points']);
    }
}
