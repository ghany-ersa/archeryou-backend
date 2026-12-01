<?php

namespace App\Support\Scoring;

use App\Models\TrainingSession;
use Illuminate\Support\Collection;

/**
 * Per-session and per-template progress figures, as documented in docs/api-contract.md.
 *
 * Mirrors mobile/lib/core/scoring/session_stats.dart so a coach reading the API sees the
 * same numbers the athlete sees from their local database.
 */
class ProgressStats
{
    /**
     * Sessions grouped by round template, ordered the way the app picks its default template:
     * most sessions first, newest wins a tie. Sessions without arrows are left out.
     *
     * @param  Collection<int, TrainingSession>  $sessions  with roundTemplate.scoringProfile and ends.arrows loaded
     * @return list<array<string, mixed>>
     */
    public static function byTemplate(Collection $sessions): array
    {
        return $sessions
            ->map(fn (TrainingSession $s) => ['session' => $s, 'stats' => self::forSession($s)])
            ->filter(fn (array $row) => $row['stats']['arrows'] > 0)
            // Oldest first; same-day sessions ordered by id (UUID v7 is time-ordered).
            ->sortBy(fn (array $row) => [$row['stats']['date'], $row['stats']['id']])
            ->groupBy(fn (array $row) => $row['session']->roundTemplate->code)
            ->map(fn (Collection $rows, string $code) => [
                'round_template_code' => $code,
                'round_template_name' => $rows->first()['session']->roundTemplate->name,
                'sessions_count' => $rows->count(),
                'summary' => self::summary($rows->pluck('stats.total')->all()),
                'sessions' => $rows->pluck('stats')->values()->all(),
            ])
            ->sortByDesc(fn (array $group) => [
                $group['sessions_count'],
                $group['sessions'][$group['sessions_count'] - 1]['date'],
                $group['sessions'][$group['sessions_count'] - 1]['id'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function forSession(TrainingSession $session): array
    {
        // Miss zones come from the profile rather than a hardcoded "M" label, because profiles
        // are data: a club round may spell its miss zone differently.
        $missLabels = array_column(
            array_filter($session->roundTemplate->scoringProfile->zones, fn (array $z) => $z['is_miss'] ?? false),
            'label'
        );

        $endTotals = [];
        $total = $arrows = $x = $tens = $misses = 0;

        foreach ($session->ends as $end) {
            $endTotal = 0;
            foreach ($end->arrows as $arrow) {
                $endTotal += $arrow->value;
                $arrows++;
                $x += $arrow->is_x ? 1 : 0;
                $tens += $arrow->value === 10 ? 1 : 0;
                $misses += in_array($arrow->label, $missLabels, true) ? 1 : 0;
            }
            $endTotals[] = $endTotal;
            $total += $endTotal;
        }

        return [
            'id' => $session->id,
            'date' => $session->date->toDateString(),
            'total' => $total,
            'arrows' => $arrows,
            'avg_per_arrow' => $arrows === 0 ? 0.0 : round($total / $arrows, 2),
            'x' => $x,
            'tens' => $tens,
            'misses' => $misses,
            'end_std_dev' => round(self::populationStdDev($endTotals), 2),
        ];
    }

    /**
     * @param  list<int>  $totals  chronological, non-empty
     * @return array<string, mixed>
     */
    private static function summary(array $totals): array
    {
        $n = count($totals);
        $from5 = max(0, $n - 5);
        $avgLast5 = self::mean(array_slice($totals, $from5));
        // The five sessions before those (fewer early on); null trend until there are more than five.
        $previous = array_slice($totals, max(0, $n - 10), $from5 - max(0, $n - 10));

        return [
            'pb' => max($totals),
            'last' => $totals[$n - 1],
            'avg_last_5' => round($avgLast5, 2),
            'trend' => $previous === [] ? null : round($avgLast5 - self::mean($previous), 2),
        ];
    }

    /**
     * @param  list<int|float>  $xs
     */
    private static function mean(array $xs): float
    {
        return $xs === [] ? 0.0 : array_sum($xs) / count($xs);
    }

    /**
     * @param  list<int|float>  $xs
     */
    public static function populationStdDev(array $xs): float
    {
        if ($xs === []) {
            return 0.0;
        }

        $mean = self::mean($xs);

        return sqrt(self::mean(array_map(fn ($x) => ($x - $mean) ** 2, $xs)));
    }
}
