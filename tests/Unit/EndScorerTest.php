<?php

use App\Support\Scoring\EndScorer;

$shared = dirname(__DIR__, 3).'/shared';
$profiles = array_column(json_decode(file_get_contents("$shared/scoring-profiles.json"), true), 'zones', 'code');
$cases = json_decode(file_get_contents("$shared/fixtures/scoring/end-cases.json"), true);

it('scores shared end fixtures', function (array $case) use ($profiles) {
    expect((new EndScorer($profiles[$case['profile']]))->score($case['arrows'], $case['arrows_per_end'] ?? null))
        ->toBe($case['expect']);
})->with(array_combine(array_column($cases, 'name'), array_map(fn ($c) => [$c], $cases)));

it('rejects unknown labels', function () use ($profiles) {
    (new EndScorer($profiles['face1_5']))->score(['X']);
})->throws(InvalidArgumentException::class);

$positions = json_decode(file_get_contents("$shared/fixtures/scoring/position-cases.json"), true);

it('scores shared position fixtures (AR-046)', function (array $case) use ($profiles) {
    expect((new EndScorer($profiles[$case['profile']]))->zoneAt($case['x'], $case['y'])['label'])->toBe($case['expect']);
})->with(array_combine(array_column($positions, 'name'), array_map(fn ($c) => [$c], $positions)));
