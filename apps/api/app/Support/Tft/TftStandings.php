<?php

namespace App\Support\Tft;

/** Cumulative standings with the tie-breakers agreed for NEXORA. Framework-free. */
final class TftStandings
{
    /**
     * Order: total points, then more 1st places, then more 2nd places, then the better placement in the latest round,
     * then lowest id (so the order is stable). Entrants equal on all four real criteria share a rank.
     *
     * @param list<array{id: int, results: array<int, array{placement: ?int, points: int}>}> $entrants
     *        `results` is keyed by round number and holds only published rounds
     *
     * @return list<array{id: int, rank: int, points: int, firsts: int, seconds: int, latest_placement: ?int, results: array}>
     */
    public static function rank(array $entrants): array
    {
        $rows = [];
        foreach ($entrants as $e) {
            $points = $firsts = $seconds = 0;
            foreach ($e['results'] as $r) {
                $points += $r['points'];
                $firsts += $r['placement'] === 1 ? 1 : 0;
                $seconds += $r['placement'] === 2 ? 1 : 0;
            }
            $latest = null;
            if ($e['results']) {
                $latest = $e['results'][max(array_keys($e['results']))]['placement'];
            }
            $rows[] = ['id' => $e['id'], 'points' => $points, 'firsts' => $firsts, 'seconds' => $seconds, 'latest_placement' => $latest, 'results' => $e['results']];
        }

        usort($rows, fn ($a, $b) =>
            [$b['points'], $b['firsts'], $b['seconds'], $a['latest_placement'] ?? PHP_INT_MAX, $a['id']]
            <=> [$a['points'], $a['firsts'], $a['seconds'], $b['latest_placement'] ?? PHP_INT_MAX, $b['id']]);

        $previous = null;
        foreach ($rows as $i => &$row) {
            $key = [$row['points'], $row['firsts'], $row['seconds'], $row['latest_placement']];
            $row['rank'] = ($previous !== null && $key === $previous['key']) ? $previous['rank'] : $i + 1;
            $previous = ['key' => $key, 'rank' => $row['rank']];
        }

        return $rows;
    }
}
