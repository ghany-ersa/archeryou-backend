<?php

namespace App\Support\Scoring;

use InvalidArgumentException;

class EndScorer
{
    private array $zones;

    /** Scored rings, innermost first: what a position is matched against. */
    private array $rings;

    public function __construct(array $zones)
    {
        $this->zones = array_column($zones, null, 'label');
        $this->rings = array_values(array_filter($zones, fn ($z) => ! ($z['is_miss'] ?? false) && isset($z['r'])));
        usort($this->rings, fn ($a, $b) => $a['r'] <=> $b['r']);
    }

    /** The profile has ring radii, so an arrow can be placed on the face (AR-045, AR-046). */
    public function canPlot(): bool
    {
        return $this->rings !== [];
    }

    /**
     * The zone at a position on the face: centre (0, 0), outer edge of the outer ring at 1, the
     * same convention as `arrows.x/y` and the app's `ScoringProfile.zoneAt`. An arrow on a line
     * scores the higher zone; outside the outer ring is a miss. Cases shared with Dart live in
     * `shared/fixtures/scoring/position-cases.json`.
     */
    public function zoneAt(float $x, float $y): array
    {
        $distance = sqrt($x * $x + $y * $y);
        foreach ($this->rings as $ring) {
            // Same tolerance as the app, so a point computed exactly on a line stays inside.
            if ($distance <= $ring['r'] + 1e-9) {
                return $this->zone($ring['label']);
            }
        }
        foreach ($this->zones as $label => $zone) {
            if ($zone['is_miss'] ?? false) {
                return $this->zone((string) $label);
            }
        }

        return ['label' => 'M', 'value' => 0, 'is_x' => false, 'is_miss' => true];
    }

    public function zone(string $label): array
    {
        $zone = $this->zones[$label] ?? throw new InvalidArgumentException("Unknown zone label [$label].");

        return [
            'label' => $label,
            'value' => (int) $zone['value'],
            'is_x' => (bool) ($zone['is_x'] ?? false),
            'is_miss' => (bool) ($zone['is_miss'] ?? false),
        ];
    }

    /**
     * Arrows keep the order they were shot in: nothing here sorts them, because that order is
     * what a replay plays back.
     *
     * `$arrowsPerEnd` applies the World Archery excess-arrow rule: shoot more arrows than the
     * round allows and only the lowest scoring ones count. The highest ones come back as
     * positions in `dropped_idx` (ascending); on equal value the one recorded first goes.
     */
    public function score(array $labels, ?int $arrowsPerEnd = null): array
    {
        $zones = array_map($this->zone(...), array_values($labels));
        $droppedIdx = [];

        if ($arrowsPerEnd !== null && count($zones) > $arrowsPerEnd) {
            $ranked = array_keys($zones);
            usort($ranked, fn (int $i, int $j) => [$zones[$i]['is_miss'], $zones[$j]['value'], $zones[$j]['is_x'], $i]
                <=> [$zones[$j]['is_miss'], $zones[$i]['value'], $zones[$i]['is_x'], $j]);
            $droppedIdx = array_slice($ranked, 0, count($zones) - $arrowsPerEnd);
            sort($droppedIdx);
        }

        $counting = array_diff_key($zones, array_flip($droppedIdx));

        return [
            'total' => array_sum(array_column($counting, 'value')),
            'x' => count(array_filter($counting, fn ($z) => $z['is_x'])),
            'tens' => count(array_filter($counting, fn ($z) => $z['value'] === 10)),
            'misses' => count(array_filter($counting, fn ($z) => $z['is_miss'])),
            'dropped' => array_map(fn (int $i) => $zones[$i]['label'], $droppedIdx),
            'dropped_idx' => $droppedIdx,
        ];
    }
}
