<?php

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\RoundTemplate;
use App\Models\ScoreAuditLog;
use App\Models\TrainingSession;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-12-07 03:00:00');
    seedCatalog();
    $this->club = Club::create(['name' => 'Klub']);
    $this->coach = staff('coach', $this->club);
    $this->pertemuan = ClubSession::create([
        'id' => (string) Str::uuid7(), 'club_id' => $this->club->id, 'date' => '2026-12-07', 'leaderboard_enabled' => true,
    ]);
    $this->athlete = fn (string $name, int $born = 1995) => makeAthlete($this->club->id, ['name' => $name, 'birth_year' => $born]);
});

/** A session linked to the pertemuan: $ends rows of six labels each. */
function shoot($test, $athlete, array $end, int $ends = 6, string $template = 'horsebow_20m_10ring'): TrainingSession
{
    $session = makeSession($athlete, '2026-12-07', array_fill(0, $ends, $end), $template);
    $session->update(['club_session_id' => $test->pertemuan->id]);

    return $session;
}

it('ranks finished sessions per round with the README tie-break (AR-068)', function () {
    $andi = ($this->athlete)('Andi');
    $budi = ($this->athlete)('Budi');
    $dodi = ($this->athlete)('Dodi');
    $eka = ($this->athlete)('Eka');
    $cici = ($this->athlete)('Cici', 2016); // 10 years old: name hidden by default
    $fani = ($this->athlete)('Fani');

    shoot($this, $andi, ['10', '10', '10', '10', '10', '10']);  // 360
    $budiBest = shoot($this, $budi, ['10', '10', '10', '10', '10', 'M']); // 300, 30 tens
    shoot($this, $budi, ['1', '1', '1', '1', '1', '1']);        // worse: the best one counts
    $dodiSession = shoot($this, $dodi, ['10', '10', '10', '10', '9', '1']); // 300, 24 tens
    shoot($this, $eka, ['10', '10', '10', '10', '10', 'M']);    // ties Budi
    shoot($this, $cici, ['9', '9', '9', '9', '9', '9'], ends: 2); // still shooting
    shoot($this, $fani, ['5', '4', '4', '3', '5', '5'], template: 'horsebow_10m');
    // A personal plan never ranks.
    $plan = RoundTemplate::create([
        'code' => 'my-plan', 'name' => 'Rencana', 'user_id' => $fani->user_id, 'scoring_profile_id' => RoundTemplate::where('code', 'horsebow_10m')->value('scoring_profile_id'),
        'face_cm' => 40, 'distance_m' => 10, 'arrows_per_end' => 6, 'ends' => 1,
    ]);
    shoot($this, $fani, ['5', '5', '5', '5', '5', '5'], ends: 1, template: 'my-plan');
    ScoreAuditLog::create(['end_id' => $dodiSession->ends()->value('id'), 'user_id' => $this->coach->id, 'action' => 'created', 'source' => 'coach']);

    Sanctum::actingAs($budi->user);
    $data = $this->getJson("/api/club-sessions/{$this->pertemuan->id}/leaderboard")->assertOk()->json('data');

    expect($data['status'])->toBe('live')
        ->and(array_column($data['groups'], 'round_template_code'))->toBe(['horsebow_10m', 'horsebow_20m_10ring']);
    $g = $data['groups'][1];
    expect($g['max_score'])->toBe(360)
        ->and(array_map(fn ($r) => [$r['rank'], $r['name'], $r['total']], $g['ranked']))->toBe([
            [1, 'Andi', 360], [2, 'Budi', 300], [2, 'Eka', 300], [4, 'Dodi', 300],
        ])
        ->and($g['ranked'][1])->toMatchArray(['is_me' => true, 'training_session_id' => $budiBest->id, 'tens' => 30])
        ->and($g['ranked'][0]['training_session_id'])->toBeNull()
        ->and($g['ranked'][3]['by_coach'])->toBeTrue()
        ->and($g['in_progress'])->toHaveCount(1)
        ->and($g['in_progress'][0])->toMatchArray(['name' => 'Atlet anonim', 'ends_done' => 2, 'total' => 108]);
    expect($data['groups'][0]['ranked'])->toHaveCount(1)
        ->and($data['me'])->toBe(['hidden' => false, 'hidden_by_default' => true]);

    // Cici sees her own name; the coach sees every name and athlete.
    Sanctum::actingAs($cici->user);
    $this->getJson("/api/club-sessions/{$this->pertemuan->id}/leaderboard")
        ->assertJsonPath('data.groups.1.in_progress.0.name', 'Cici')
        ->assertJsonPath('data.me.hidden', true);
    Sanctum::actingAs($this->coach);
    $this->getJson("/api/club-sessions/{$this->pertemuan->id}/leaderboard")
        ->assertJsonPath('data.groups.1.in_progress.0.name', 'Cici')
        ->assertJsonPath('data.groups.1.ranked.0.athlete_id', $andi->id);
});

it('lets a coach hide a score and an athlete hide their name', function () {
    $andi = ($this->athlete)('Andi');
    $budi = ($this->athlete)('Budi');
    $top = shoot($this, $andi, ['10', '10', '10', '10', '10', '10']);
    shoot($this, $budi, ['9', '9', '9', '9', '9', '9']);

    Sanctum::actingAs($this->coach);
    $this->postJson("/api/club/sessions/{$this->pertemuan->id}/leaderboard/hidden", ['training_session_id' => $top->id, 'hidden' => true])
        ->assertOk()
        ->assertJsonPath('data.groups.0.ranked.0.name', 'Budi')
        ->assertJsonPath('data.hidden.0.name', 'Andi');

    Sanctum::actingAs($budi->user);
    $this->getJson("/api/club-sessions/{$this->pertemuan->id}/leaderboard")
        ->assertJsonCount(1, 'data.groups.0.ranked')
        ->assertJsonPath('data.hidden', []);
    $this->postJson("/api/club/sessions/{$this->pertemuan->id}/leaderboard/hidden", ['training_session_id' => $top->id, 'hidden' => false])
        ->assertForbidden();

    $this->patchJson('/api/my/leaderboard', ['hidden' => true])->assertOk()->assertJsonPath('data', ['hidden' => true, 'hidden_by_default' => false]);
    Sanctum::actingAs($andi->user);
    $this->getJson("/api/club-sessions/{$this->pertemuan->id}/leaderboard")->assertJsonPath('data.groups.0.ranked.0.name', 'Atlet anonim');
    Sanctum::actingAs($budi->user);
    $this->patchJson('/api/my/leaderboard', ['hidden' => null])->assertJsonPath('data.hidden', false);
});

it('shows the leaderboard only when turned on, and only to participants', function () {
    $budi = ($this->athlete)('Budi');
    $sari = ($this->athlete)('Sari');
    $other = makeAthlete(Club::create(['name' => 'Lain'])->id);

    Sanctum::actingAs($this->coach);
    $this->patchJson("/api/club/sessions/{$this->pertemuan->id}", ['leaderboard_enabled' => false])
        ->assertJsonPath('data.leaderboard_enabled', false);
    $this->getJson("/api/club-sessions/{$this->pertemuan->id}/leaderboard")->assertOk(); // the coach always can

    Sanctum::actingAs($budi->user);
    $this->getJson("/api/club-sessions/{$this->pertemuan->id}/leaderboard")
        ->assertForbidden()->assertJsonPath('message', 'Peringkat pertemuan ini tidak ditampilkan.');
    $this->getJson('/api/my/club-sessions?from=2026-12-01&to=2026-12-07')->assertJsonPath('data.0.leaderboard_enabled', false);

    $this->pertemuan->refresh()->update(['leaderboard_enabled' => true]);
    $this->pertemuan->invitedAthletes()->sync([$sari->id]);
    $this->getJson("/api/club-sessions/{$this->pertemuan->id}/leaderboard")->assertForbidden();
    Sanctum::actingAs($sari->user);
    $this->getJson("/api/club-sessions/{$this->pertemuan->id}/leaderboard")->assertOk();
    Sanctum::actingAs($other->user);
    $this->getJson("/api/club-sessions/{$this->pertemuan->id}/leaderboard")->assertNotFound();

    $this->travelTo('2026-12-08 01:00:00');
    Sanctum::actingAs($sari->user);
    $this->getJson("/api/club-sessions/{$this->pertemuan->id}/leaderboard")->assertJsonPath('data.status', 'final');
});
