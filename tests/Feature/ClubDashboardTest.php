<?php

use App\Models\Club;
use App\Models\ClubSession;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-12-28 09:00:00');
    seedCatalog();
    $this->club = Club::create(['name' => 'Klub']);
    $this->coach = staff('coach', $this->club);
    Sanctum::actingAs($this->coach);
});

it('summarises the club for the coach (AR-016)', function () {
    $rising = makeAthlete($this->club->id, ['name' => 'Andi']);
    $falling = makeAthlete($this->club->id, ['name' => 'Bima']);
    $idle = makeAthlete($this->club->id, ['name' => 'Cici']);
    $flat = makeAthlete($this->club->id, ['name' => 'Dodi']);

    // Previous period (Nov 3 – Nov 30) vs this period (Dec 1 – Dec 28), 1–10 face.
    makeSession($rising, '2026-11-20', [['6', '6']]);   // 60%
    makeSession($rising, '2026-12-20', [['8', '8']]);   // 80%
    makeSession($falling, '2026-11-20', [['9', '9']]);  // 90%
    makeSession($falling, '2026-12-27', [['7', '7']]);  // 70%
    makeSession($flat, '2026-11-25', [['8', '8']]);     // 80%
    makeSession($flat, '2026-12-26', [['8', '8']]);     // 80%
    makeSession($flat, '2026-12-27', [['8', '8']]);
    // 1–5 face lands on the same scale: 4 of 5 = 80%.
    makeSession($rising, '2026-12-21', [['4', '4']], 'horsebow_20m');

    $pertemuan = ClubSession::create(['id' => (string) Str::uuid7(), 'club_id' => $this->club->id, 'date' => '2026-12-14']);
    $pertemuan->attendances()->createMany([
        ['athlete_id' => $rising->id, 'status' => 'present'],
        ['athlete_id' => $falling->id, 'status' => 'late'],
        ['athlete_id' => $idle->id, 'status' => 'absent'],
    ]);

    $data = $this->getJson('/api/club/dashboard')->assertOk()->json('data');

    expect($data)->members->toBe(4)
        ->and($data['from'])->toBe('2026-12-01')
        ->and($data['active_7d'])->toBe(2) // Bima (27th), Dodi (27th); Andi's last is the 21st
        ->and($data['sessions'])->toBe(5)
        ->and($data['attendance_rate'])->toEqual(50) // 2 of 4 members
        ->and($data['pertemuan'][0])->toMatchArray(['date' => '2026-12-14', 'present' => 2, 'total' => 4]);

    $byName = collect($data['athletes'])->keyBy('name');
    expect($byName['Andi'])->toMatchArray(['score_pct' => 80.0, 'previous_score_pct' => 60.0, 'change_pct' => 20.0, 'flag' => null])
        ->and($byName['Bima'])->toMatchArray(['change_pct' => -20.0, 'flag' => 'declining'])
        ->and($byName['Cici'])->toMatchArray(['sessions' => 0, 'last_session_date' => null, 'flag' => 'inactive'])
        ->and($byName['Dodi'])->toMatchArray(['change_pct' => 0.0, 'flag' => 'flat']);
    expect(array_column($data['needs_attention'], 'name'))->toBe(['Bima', 'Cici', 'Dodi']);
});

it('counts only training the club may see, and only for coaches', function () {
    $athlete = makeAthlete(null, ['name' => 'Eka']);
    makeSession($athlete, '2026-12-20', [['9', '9']]); // before joining
    $this->travel(1)->hours();
    $athlete->moveToClub($this->club->id);

    $this->getJson('/api/club/dashboard')
        ->assertJsonPath('data.sessions', 0)
        ->assertJsonPath('data.athletes.0.flag', 'inactive');

    Sanctum::actingAs($athlete->user);
    $this->getJson('/api/club/dashboard')->assertForbidden();
});
