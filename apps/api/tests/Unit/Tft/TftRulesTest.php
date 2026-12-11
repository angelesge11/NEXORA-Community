<?php

namespace Tests\Unit\Tft;

use App\Support\RuleViolation;
use App\Support\Tft\TftRules;
use PHPUnit\Framework\TestCase;

class TftRulesTest extends TestCase
{
    private function refusal(callable $fn): RuleViolation
    {
        try {
            $fn();
        } catch (RuleViolation $e) {
            return $e;
        }
        $this->fail('Expected a RuleViolation');
    }

    public function test_formats_and_sizes(): void
    {
        $this->assertSame('tft_solo', TftRules::formatForMode('solo'));
        $this->assertSame('tft_double_up', TftRules::formatForMode('double_up'));
        $this->assertSame(422, $this->refusal(fn () => TftRules::formatForMode('5v5'))->status);

        $this->assertSame(8, TftRules::lobbyMax('tft_solo'));
        $this->assertSame(4, TftRules::lobbyMax('tft_double_up'));
        $this->assertSame(6, TftRules::lobbyMin('tft_solo'));
        $this->assertSame(3, TftRules::lobbyMin('tft_double_up'));
    }

    public function test_defaults_are_the_agreed_point_tables(): void
    {
        $this->assertSame(['rounds' => 4, 'points' => [8, 7, 6, 5, 4, 3, 2, 1]], TftRules::defaults('tft_solo'));
        $this->assertSame(['rounds' => 4, 'points' => [4, 3, 2, 1]], TftRules::defaults('tft_double_up'));
    }

    public function test_empty_input_gives_the_defaults(): void
    {
        $this->assertSame(TftRules::defaults('tft_solo'), TftRules::normalize('tft_solo', []));
        $this->assertSame(TftRules::defaults('tft_double_up'), TftRules::normalize('tft_double_up', []));
    }

    public function test_custom_rounds_and_points_are_accepted(): void
    {
        $rules = TftRules::normalize('tft_solo', ['rounds' => 6, 'points' => [10, 8, 6, 5, 4, 3, 2, 2]]);
        $this->assertSame(6, $rules['rounds']);
        $this->assertSame([10, 8, 6, 5, 4, 3, 2, 2], $rules['points'], 'equal neighbours are allowed');
        $this->assertSame(['rounds' => 1, 'points' => [4, 3, 2, 1]], TftRules::normalize('tft_double_up', ['rounds' => 1]));
    }

    public function test_unknown_keys_are_dropped(): void
    {
        $rules = TftRules::normalize('tft_solo', ['rounds' => 3, 'status' => 'completed', 'format' => 'x']);
        $this->assertSame(['rounds', 'points'], array_keys($rules));
    }

    public function test_invalid_rounds_are_refused(): void
    {
        foreach ([0, 13, -1, '4', 4.5, null, true] as $bad) {
            $this->assertSame(422, $this->refusal(fn () => TftRules::normalize('tft_solo', ['rounds' => $bad]))->status, 'rounds='.var_export($bad, true));
        }
        TftRules::normalize('tft_solo', ['rounds' => 12]); // the boundary is allowed
        $this->addToAssertionCount(1);
    }

    public function test_invalid_points_are_refused(): void
    {
        $cases = [
            'too few' => [8, 7, 6],
            'too many' => [9, 8, 7, 6, 5, 4, 3, 2, 1],
            'increasing' => [1, 2, 3, 4, 5, 6, 7, 8],
            'one increase' => [8, 7, 6, 5, 6, 3, 2, 1],
            'negative' => [8, 7, 6, 5, 4, 3, 2, -1],
            'too big' => [101, 7, 6, 5, 4, 3, 2, 1],
            'strings' => ['8', '7', '6', '5', '4', '3', '2', '1'],
            'floats' => [8.0, 7, 6, 5, 4, 3, 2, 1],
            'not a list' => ['a' => 8, 'b' => 7, 'c' => 6, 'd' => 5, 'e' => 4, 'f' => 3, 'g' => 2, 'h' => 1],
            'not an array' => 'lots',
        ];
        foreach ($cases as $name => $points) {
            $this->assertSame(422, $this->refusal(fn () => TftRules::normalize('tft_solo', ['points' => $points]))->status, $name);
        }
        // Double Up needs exactly four values
        $this->assertSame(422, $this->refusal(fn () => TftRules::normalize('tft_double_up', ['points' => [8, 7, 6, 5, 4, 3, 2, 1]]))->status);
    }
}
