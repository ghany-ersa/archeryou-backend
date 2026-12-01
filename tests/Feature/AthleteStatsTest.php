<?php

use App\Models\Club;
use Database\Seeders\ScoringDataSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(ScoringDataSeeder::class);
    $this->club = Club::create(['name' => 'Klub A']);
    $this->athlete = makeAthlete($this->club->id);
    $this->url = "/api/club/athletes/{$this->athlete->id}/stats";
});

it('computes per-session figures from the arrows', function () {
    makeSession($this->athlete, '2026-11-01', [['X', '9', '9'], ['8', '8', 'M']]);
    Sanctum::actingAs(staff('coach', $this->club));

    $this->getJson($this->url)->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.round_template_code', 'wa_720_70m')
        ->assertJsonPath('data.0.sessions_count', 1)
        ->assertJsonPath('data.0.sessions.0.date', '2026-11-01')
        ->assertJsonPath('data.0.sessions.0.total', 44)       // 28 + 16
        ->assertJsonPath('data.0.sessions.0.arrows', 6)
        ->assertJsonPath('data.0.sessions.0.avg_per_arrow', 7.33)
        ->assertJsonPath('data.0.sessions.0.x', 1)
        ->assertJsonPath('data.0.sessions.0.tens', 1)         // X counts as a ten
        ->assertJsonPath('data.0.sessions.0.misses', 1)
        ->assertJsonPath('data.0.sessions.0.end_std_dev', 6); // mean 22, deviations ±6
});

it('summarises a template chronologically with pb, last average and trend', function () {
    // Totals 10..60, oldest first, each written out of order to prove the server sorts by date.
    foreach ([5 => 60, 1 => 20, 3 => 40, 0 => 10, 4 => 50, 2 => 30] as $day => $total) {
        makeSession($this->athlete, sprintf('2026-11-%02d', $day + 1), [array_fill(0, $total / 10, '10')]);
    }
    Sanctum::actingAs(staff('coach', $this->club));

    $response = $this->getJson($this->url)->assertOk();

    expect($response->json('data.0.sessions.*.total'))->toBe([10, 20, 30, 40, 50, 60])
        ->and($response->json('data.0.summary'))->toBe([
            'pb' => 60,
            'last' => 60,
            'avg_last_5' => 40,  // mean of 20..60
            'trend' => 30,       // 40 - mean of the single earlier session
        ]);
});

it('reports no trend until there are more than five sessions', function () {
    foreach (range(1, 5) as $day) {
        makeSession($this->athlete, sprintf('2026-11-%02d', $day), [['10', '9']]);
    }
    Sanctum::actingAs(staff('coach', $this->club));

    $this->getJson($this->url)->assertOk()
        ->assertJsonPath('data.0.summary.trend', null)
        ->assertJsonPath('data.0.summary.avg_last_5', 19);
});

it('groups by round template, most used first', function () {
    makeSession($this->athlete, '2026-11-01', [['9']], 'wa_720_70m');
    makeSession($this->athlete, '2026-11-02', [['9']], 'wa_720_70m');
    makeSession($this->athlete, '2026-11-03', [['9']], 'wa_indoor_18m');
    Sanctum::actingAs(staff('coach', $this->club));

    expect($this->getJson($this->url)->assertOk()->json('data.*.round_template_code'))
        ->toBe(['wa_720_70m', 'wa_indoor_18m']);
});

it('skips sessions without arrows and sessions that were deleted', function () {
    makeSession($this->athlete, '2026-11-01', [['9']]);
    makeSession($this->athlete, '2026-11-02', [[]]);
    makeSession($this->athlete, '2026-11-03', [['10']])->delete();
    Sanctum::actingAs(staff('coach', $this->club));

    $this->getJson($this->url)->assertOk()
        ->assertJsonPath('data.0.sessions_count', 1)
        ->assertJsonPath('data.0.sessions.0.date', '2026-11-01');
});

it('returns an empty list for an athlete without sessions', function () {
    Sanctum::actingAs(staff('coach', $this->club));

    $this->getJson($this->url)->assertOk()->assertExactJson(['data' => []]);
});

it('forbids reading stats of another club or as a non-staff role', function () {
    $other = makeAthlete(Club::create(['name' => 'Klub B'])->id);

    Sanctum::actingAs(staff('coach', $this->club));
    $this->getJson("/api/club/athletes/{$other->id}/stats")->assertForbidden();

    Sanctum::actingAs($this->athlete->user);
    $this->getJson($this->url)->assertForbidden();
});
