<?php

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\ScoreAuditLog;
use App\Models\TrainingSession;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    seedCatalog();
    $this->club = Club::create(['name' => 'Klub']);
    $this->coach = staff('coach', $this->club);
    $this->budi = makeAthlete($this->club->id);
    $this->pertemuan = ClubSession::create(['id' => (string) Str::uuid7(), 'club_id' => $this->club->id, 'date' => '2026-12-07']);
    Sanctum::actingAs($this->coach);
});

function coachStart($test, array $overrides = []): string
{
    $id = (string) Str::uuid7();
    $test->postJson('/api/training-sessions', [
        'id' => $id, 'athlete_id' => $test->budi->id, 'club_session_id' => $test->pertemuan->id,
        'round_template_code' => 'horsebow_20m', 'date' => '2026-12-07', ...$overrides,
    ])->assertCreated();

    return $id;
}

it('lets a coach score a member during a pertemuan (AR-017)', function () {
    $id = coachStart($this);
    expect(TrainingSession::find($id))->athlete_id->toBe($this->budi->id)->club_session_id->toBe($this->pertemuan->id);

    $this->putJson("/api/training-sessions/$id/ends/1", ['base_version' => 0, 'arrows' => [
        ['idx' => 0, 'label' => '5'], ['idx' => 1, 'label' => '3'],
    ]])->assertCreated();
    $this->getJson("/api/training-sessions/$id")->assertOk()->assertJsonPath('data.ends.0.arrows.1.label', '3');
    expect(ScoreAuditLog::sole())->source->toBe('coach')->user_id->toBe($this->coach->id);

    // The athlete sees it as their own and can keep scoring.
    Sanctum::actingAs($this->budi->user);
    $this->getJson('/api/training-sessions')->assertJsonPath('data.0.id', $id);
    $this->putJson("/api/training-sessions/$id/ends/2", ['base_version' => 0, 'arrows' => [['idx' => 0, 'label' => '4']]])
        ->assertCreated();
    $this->getJson("/api/club/sessions/{$this->pertemuan->id}")->assertForbidden();

    Sanctum::actingAs($this->coach);
    $this->getJson("/api/club/sessions/{$this->pertemuan->id}")
        ->assertJsonPath('data.attendance.0.training_session_id', $id)
        ->assertJsonPath('data.attendance.0.total', 12);
});

it('keeps coaches to their own members, pertemuan and catalog', function () {
    $other = Club::create(['name' => 'Lain']);
    $outsider = makeAthlete($other->id);
    $foreignPertemuan = ClubSession::create(['id' => (string) Str::uuid7(), 'club_id' => $other->id, 'date' => '2026-12-07']);

    $this->postJson('/api/training-sessions', ['id' => (string) Str::uuid7(), 'athlete_id' => $outsider->id,
        'club_session_id' => $this->pertemuan->id, 'round_template_code' => 'horsebow_20m', 'date' => '2026-12-07'])
        ->assertUnprocessable()->assertJsonValidationErrors('athlete_id');
    $this->postJson('/api/training-sessions', ['id' => (string) Str::uuid7(), 'athlete_id' => $this->budi->id,
        'club_session_id' => $foreignPertemuan->id, 'round_template_code' => 'horsebow_20m', 'date' => '2026-12-07'])
        ->assertUnprocessable()->assertJsonValidationErrors('club_session_id');
    $this->postJson('/api/training-sessions', ['id' => (string) Str::uuid7(), 'athlete_id' => $this->budi->id,
        'round_template_code' => 'horsebow_20m', 'date' => '2026-12-07'])
        ->assertUnprocessable()->assertJsonValidationErrors('club_session_id');

    // The athlete's own training outside a pertemuan stays theirs.
    $own = makeSession($this->budi, '2026-12-06', [['5']]);
    $this->getJson("/api/training-sessions/{$own->id}")->assertForbidden();
    $this->putJson("/api/training-sessions/{$own->id}/ends/2", ['base_version' => 0, 'arrows' => []])->assertForbidden();
    $this->deleteJson("/api/training-sessions/{$own->id}")->assertForbidden();

    // After the athlete leaves, the coach loses access to sessions scored earlier.
    $id = coachStart($this);
    $this->budi->moveToClub(null);
    $this->getJson("/api/training-sessions/$id")->assertForbidden();
});

it('returns an empty list for a coach without an athlete profile', function () {
    $this->getJson('/api/training-sessions')->assertOk()->assertJsonPath('data', [])->assertJsonPath('deleted_ids', []);
});

it('returns an empty pertemuan list for a coach without an athlete profile', function () {
    $this->getJson('/api/my/club-sessions')->assertOk()->assertExactJson(['data' => []]);
});

it('lets an athlete link training to today\'s pertemuan only', function () {
    $this->travelTo('2026-12-08 01:00:00'); // 08:00 WIB
    $today = ClubSession::create(['id' => (string) Str::uuid7(), 'club_id' => $this->club->id, 'date' => '2026-12-08']);
    $past = ClubSession::create(['id' => (string) Str::uuid7(), 'club_id' => $this->club->id, 'date' => '2026-12-06']);
    Sanctum::actingAs($this->budi->user);
    $start = fn (string $pertemuan, string $date) => $this->postJson('/api/training-sessions', [
        'id' => (string) Str::uuid7(), 'round_template_code' => 'horsebow_20m', 'date' => $date, 'club_session_id' => $pertemuan,
    ]);

    $start($today->id, '2026-12-08')->assertCreated();
    $start($past->id, '2026-12-06')->assertUnprocessable()
        ->assertJsonPath('errors.club_session_id.0', 'Latihan hanya bisa ditautkan ke pertemuan hari ini.');
    $start($past->id, '2026-12-08')->assertUnprocessable()->assertJsonValidationErrors('club_session_id');
    // Training without a pertemuan keeps any date.
    $this->postJson('/api/training-sessions', ['id' => (string) Str::uuid7(), 'round_template_code' => 'horsebow_20m', 'date' => '2026-12-01'])
        ->assertCreated();

    // 06:00 WIB is still yesterday on the UTC server: the athlete's today counts.
    $this->travelTo('2026-12-08 23:00:00');
    $tomorrow = ClubSession::create(['id' => (string) Str::uuid7(), 'club_id' => $this->club->id, 'date' => '2026-12-09']);
    $start($tomorrow->id, '2026-12-09')->assertCreated();

    // A coach may still fill in a pertemuan that is over (AR-017).
    Sanctum::actingAs($this->coach);
    $this->postJson('/api/training-sessions', [
        'id' => (string) Str::uuid7(), 'athlete_id' => $this->budi->id, 'club_session_id' => $past->id,
        'round_template_code' => 'horsebow_20m', 'date' => '2026-12-06',
    ])->assertCreated();
});

it('creates an athlete profile when a coach starts their own session', function () {
    $id = (string) Str::uuid7();
    $this->postJson('/api/training-sessions', ['id' => $id, 'round_template_code' => 'horsebow_20m', 'date' => '2026-12-07'])->assertCreated();

    $athlete = $this->coach->refresh()->athlete;
    expect($athlete)->not->toBeNull()->club_id->toBe($this->club->id);
    expect(TrainingSession::find($id)->athlete_id)->toBe($athlete->id);

    // A second session reuses the profile.
    $this->postJson('/api/training-sessions', ['id' => (string) Str::uuid7(), 'round_template_code' => 'horsebow_20m', 'date' => '2026-12-07'])->assertCreated();
    expect(App\Models\Athlete::where('user_id', $this->coach->id)->count())->toBe(1);
});
