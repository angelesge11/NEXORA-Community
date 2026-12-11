<?php

namespace App\Support\Tft;

use App\Support\RuleViolation;

/** Turns an organizer's lobby results into stored outcomes and points. Framework-free. */
final class TftScoring
{
    public const OUTCOMES = ['placed', 'no_show', 'disqualified'];

    /**
     * @param list<int> $participantIds ids of everyone in the lobby
     * @param list<array{participant_id: mixed, outcome: mixed, placement?: mixed}> $submitted
     * @param list<int> $points points per placement (index 0 = 1st place)
     *
     * @return array<int, array{outcome: string, placement: ?int, points: int}> keyed by participant id
     *
     * @throws RuleViolation
     */
    public static function resolve(array $participantIds, array $submitted, array $points): array
    {
        $expected = array_flip($participantIds);
        $seen = [];
        $usedPlacements = [];
        $result = [];
        $max = min(count($participantIds), count($points));

        foreach ($submitted as $row) {
            $id = $row['participant_id'] ?? null;
            if (! is_int($id) || ! isset($expected[$id])) {
                throw new RuleViolation(422, 'One of the results is for someone who is not in this lobby.');
            }
            if (isset($seen[$id])) {
                throw new RuleViolation(422, 'Each player can only have one result.');
            }
            $seen[$id] = true;

            $outcome = $row['outcome'] ?? null;
            if (! is_string($outcome) || ! in_array($outcome, self::OUTCOMES, true)) {
                throw new RuleViolation(422, 'The result must be placed, no_show or disqualified.');
            }

            $placement = $row['placement'] ?? null;

            if ($outcome === 'placed') {
                if (! is_int($placement) || $placement < 1 || $placement > $max) {
                    throw new RuleViolation(422, "A placed player needs a placement from 1 to {$max}.");
                }
                if (isset($usedPlacements[$placement])) {
                    throw new RuleViolation(422, "Two players cannot both finish in place {$placement}.");
                }
                $usedPlacements[$placement] = true;
                $result[$id] = ['outcome' => 'placed', 'placement' => $placement, 'points' => $points[$placement - 1]];
            } else {
                if ($placement !== null) {
                    throw new RuleViolation(422, 'A no-show or disqualified player has no placement.');
                }
                $result[$id] = ['outcome' => $outcome, 'placement' => null, 'points' => 0];
            }
        }

        if (count($seen) !== count($expected)) {
            throw new RuleViolation(422, 'Enter a result for every player in the lobby.');
        }

        return $result;
    }
}
