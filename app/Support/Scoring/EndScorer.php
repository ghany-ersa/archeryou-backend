<?php

namespace App\Support\Scoring;

use InvalidArgumentException;

class EndScorer
{
    private array $zones;

    public function __construct(array $zones)
    {
        $this->zones = array_column($zones, null, 'label');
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

    public function sort(array $labels): array
    {
        $zones = array_map($this->zone(...), $labels);

        usort($zones, fn ($a, $b) => [$a['is_miss'], $b['value'], $b['is_x']] <=> [$b['is_miss'], $a['value'], $a['is_x']]);

        return $zones;
    }

    /**
     * `$arrowsPerEnd` applies the World Archery excess-arrow rule: shoot more arrows than the
     * round allows and only the lowest scoring ones count. The rest come back in `dropped`.
     */
    public function score(array $labels, ?int $arrowsPerEnd = null): array
    {
        $zones = $this->sort($labels);
        $dropped = [];

        if ($arrowsPerEnd !== null && count($zones) > $arrowsPerEnd) {
            $excess = count($zones) - $arrowsPerEnd;
            $dropped = array_slice($zones, 0, $excess);
            $zones = array_slice($zones, $excess);
        }

        return [
            'sorted' => array_column($zones, 'label'),
            'total' => array_sum(array_column($zones, 'value')),
            'x' => count(array_filter($zones, fn ($z) => $z['is_x'])),
            'tens' => count(array_filter($zones, fn ($z) => $z['value'] === 10)),
            'misses' => count(array_filter($zones, fn ($z) => $z['is_miss'])),
            'dropped' => array_column($dropped, 'label'),
        ];
    }
}
