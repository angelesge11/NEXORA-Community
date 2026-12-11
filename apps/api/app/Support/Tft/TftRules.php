<?php

namespace App\Support\Tft;

use App\Support\RuleViolation;

/**
 * Tournament settings for Teamfight Tactics. Framework-free.
 *
 * Formats: tft_solo (8 players per lobby, placements 1-8) and tft_double_up (4 duos per lobby, placements 1-4).
 * `points[i]` is what placement i+1 earns, and must not increase as the placement gets worse.
 */
final class TftRules
{
    public const SOLO = 'tft_solo';
    public const DOUBLE_UP = 'tft_double_up';
    public const MAX_ROUNDS = 12;

    public static function formatForMode(string $mode): string
    {
        return match ($mode) {
            'solo' => self::SOLO,
            'double_up' => self::DOUBLE_UP,
            default => throw new RuleViolation(422, 'This event mode is not a Teamfight Tactics mode.'),
        };
    }

    /** Most entrants one lobby holds: 8 players, or 4 duos. */
    public static function lobbyMax(string $format): int
    {
        return $format === self::DOUBLE_UP ? 4 : 8;
    }

    /** Fewest entrants a lobby should have before the organizer is warned about it. */
    public static function lobbyMin(string $format): int
    {
        return $format === self::DOUBLE_UP ? 3 : 6;
    }

    public static function defaults(string $format): array
    {
        return [
            'rounds' => 4,
            'points' => $format === self::DOUBLE_UP ? [4, 3, 2, 1] : [8, 7, 6, 5, 4, 3, 2, 1],
        ];
    }

    /**
     * Merge organizer input over the defaults and validate the result.
     *
     * @return array{rounds: int, points: list<int>}
     *
     * @throws RuleViolation
     */
    public static function normalize(string $format, array $input): array
    {
        $rules = array_merge(self::defaults($format), array_intersect_key($input, ['rounds' => 1, 'points' => 1]));

        $rounds = $rules['rounds'];
        if (! is_int($rounds) || $rounds < 1 || $rounds > self::MAX_ROUNDS) {
            throw new RuleViolation(422, 'Rounds must be a whole number from 1 to '.self::MAX_ROUNDS.'.');
        }

        $points = $rules['points'];
        $expected = self::lobbyMax($format);
        if (! is_array($points) || ! array_is_list($points) || count($points) !== $expected) {
            throw new RuleViolation(422, "Give exactly {$expected} point values, one per placement.");
        }
        foreach ($points as $i => $p) {
            if (! is_int($p) || $p < 0 || $p > 100) {
                throw new RuleViolation(422, 'Points must be whole numbers from 0 to 100.');
            }
            if ($i > 0 && $p > $points[$i - 1]) {
                throw new RuleViolation(422, 'A worse placement cannot earn more points than a better one.');
            }
        }

        return ['rounds' => $rounds, 'points' => $points];
    }
}
