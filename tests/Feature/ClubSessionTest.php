<?php

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\ClubSessionAttendance;
use App\Models\TrainingSession;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-11-30 08:00:00');
    seedCatalog();
    $this->clubA = Club::create(['name' => 'Klub A']);
    $this->clubB = Club::create(['name' => 'Klub B']);
    $this->coach = staff('coach', $this->clubA);
    $this->budi = makeAthlete($this->clubA->id, ['name' => 'Budi']);
    $this->sari = makeAthlete($this->clubA->id, ['name' => 'Sari']);
    $this->id = (string) Str::uuid7();

    Sanctum::actingAs($this->coach);
});

function createSession(string $id, array $overrides = []): array
{
    return ['id' => $id, 'date' => '2026-11-28', 'title' => 'Latihan Rutin', 'note' => null,
        'round_template_code' => null, ...$overrides];
}

it('creates a pertemuan with every athlete on the attendance list', function () {
    $this->postJson('/api/club/sessions', createSession($this->id, ['round_template_code' => 'horsebow_20m_10ring']))
        ->assertOk()
        ->assertJsonPath('data.id', $this->id)
        ->assertJsonPath('data.date', '2026-11-28')
        ->assertJsonPath('data.title', 'Latihan Rutin')
        ->assertJsonPath('data.round_template_code', 'horsebow_20m_10ring')
        ->assertJsonCount(2, 'data.attendance')
        ->assertJsonPath('data.attendance.0', [
            'athlete_id' => $this->budi->id, 'athlete_name' => 'Budi', 'member' => true, 'status' => 'absent',
            'coach_note' => null, 'round_template_code' => 'horsebow_20m_10ring', 'assigned' => false,
            'training_session_id' => null, 'total' => null, 'arrows' => null, 'sessions' => [],
        ]);

    expect(ClubSession::find($this->id)->created_by)->toBe($this->coach->id);
});

it('upserts the same pertemuan id without duplicating it', function () {
    $this->postJson('/api/club/sessions', createSession($this->id))->assertOk();
    $this->postJson('/api/club/sessions', createSession($this->id, ['title' => 'Judul Baru']))->assertOk()
        ->assertJsonPath('data.title', 'Judul Baru');

    expect(ClubSession::count())->toBe(1);
});

it('rejects a round template outside the club catalog', function () {
    clubTemplate($this->clubB, 'b_18m');

    $this->postJson('/api/club/sessions', createSession($this->id, ['round_template_code' => 'b_18m']))
        ->assertUnprocessable()->assertJsonValidationErrors('round_template_code');
});

it('patches only the fields that are sent', function () {
    $this->postJson('/api/club/sessions', createSession($this->id, ['note' => 'Catatan awal']))->assertOk();

    $this->patchJson("/api/club/sessions/{$this->id}", ['date' => '2026-11-29'])->assertOk()
        ->assertJsonPath('data.date', '2026-11-29')
        ->assertJsonPath('data.title', 'Latihan Rutin')
        ->assertJsonPath('data.note', 'Catatan awal');

    $this->patchJson("/api/club/sessions/{$this->id}", ['title' => null, 'round_template_code' => 'horsebow_20m_10ring'])->assertOk()
        ->assertJsonPath('data.title', null)
        ->assertJsonPath('data.round_template_code', 'horsebow_20m_10ring');
});

it('replaces the whole attendance list, dropping entries that are left out', function () {
    $this->postJson('/api/club/sessions', createSession($this->id))->assertOk();

    $this->putJson("/api/club/sessions/{$this->id}/attendance", ['entries' => [
        ['athlete_id' => $this->budi->id, 'status' => 'present', 'coach_note' => 'Fokus pada bidik'],
        ['athlete_id' => $this->sari->id, 'status' => 'excused', 'coach_note' => null],
    ]])->assertOk()
        ->assertJsonPath('data.attendance.0.status', 'present')
        ->assertJsonPath('data.attendance.0.coach_note', 'Fokus pada bidik')
        ->assertJsonPath('data.attendance.1.status', 'excused');

    $this->putJson("/api/club/sessions/{$this->id}/attendance", ['entries' => [
        ['athlete_id' => $this->sari->id, 'status' => 'late'],
    ]])->assertOk()
        // Budi's row is gone, so he falls back to the default.
        ->assertJsonPath('data.attendance.0.status', 'absent')
        ->assertJsonPath('data.attendance.0.coach_note', null)
        ->assertJsonPath('data.attendance.1.status', 'late');

    expect(ClubSessionAttendance::count())->toBe(1);

    $this->putJson("/api/club/sessions/{$this->id}/attendance", ['entries' => []])->assertOk();
    expect(ClubSessionAttendance::count())->toBe(0);
});

it('rejects attendance for an athlete outside the club', function () {
    $outsider = makeAthlete($this->clubB->id);
    $this->postJson('/api/club/sessions', createSession($this->id))->assertOk();

    $this->putJson("/api/club/sessions/{$this->id}/attendance", ['entries' => [
        ['athlete_id' => $outsider->id, 'status' => 'present'],
    ]])->assertUnprocessable()->assertJsonValidationErrors('entries.0.athlete_id');
});

it('rejects an unknown attendance status', function () {
    $this->postJson('/api/club/sessions', createSession($this->id))->assertOk();

    $this->putJson("/api/club/sessions/{$this->id}/attendance", ['entries' => [
        ['athlete_id' => $this->budi->id, 'status' => 'sakit'],
    ]])->assertUnprocessable()->assertJsonValidationErrors('entries.0.status');
});

it('summarises attendance and linked scores in the list', function () {
    $this->postJson('/api/club/sessions', createSession($this->id))->assertOk();
    $this->putJson("/api/club/sessions/{$this->id}/attendance", ['entries' => [
        ['athlete_id' => $this->budi->id, 'status' => 'present'],
        ['athlete_id' => $this->sari->id, 'status' => 'late'],
    ]])->assertOk();

    Sanctum::actingAs($this->budi->user);
    $sessionId = (string) Str::uuid7();
    $this->postJson('/api/sync/training-sessions', sessionPayload($sessionId, (string) Str::uuid7(), 1, clubSessionId: $this->id))->assertOk();

    Sanctum::actingAs($this->coach);
    $this->getJson('/api/club/sessions')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.attendance_summary', ['present' => 1, 'absent' => 0, 'excused' => 0, 'late' => 1])
        ->assertJsonPath('data.0.athletes_scored', 1);

    $this->getJson("/api/club/sessions/{$this->id}")->assertOk()
        ->assertJsonPath('data.attendance.0.training_session_id', $sessionId)
        ->assertJsonPath('data.attendance.0.total', 19)
        ->assertJsonPath('data.attendance.0.arrows', 3)
        ->assertJsonPath('data.attendance.1.training_session_id', null)
        ->assertJsonPath('data.attendance.1.total', null);
});

it('filters the list by date, defaulting to the last 90 days', function () {
    $old = (string) Str::uuid7();
    $this->postJson('/api/club/sessions', createSession($old, ['date' => today()->subDays(120)->toDateString()]))->assertOk();
    $this->postJson('/api/club/sessions', createSession($this->id, ['date' => today()->subDays(2)->toDateString()]))->assertOk();

    expect($this->getJson('/api/club/sessions')->json('data.*.id'))->toBe([$this->id]);
    expect($this->getJson('/api/club/sessions?from=2020-01-01&to='.today()->toDateString())->json('data.*.id'))
        ->toBe([$this->id, $old]);
});

it('deletes a pertemuan without linked scores', function () {
    $this->postJson('/api/club/sessions', createSession($this->id))->assertOk();
    $this->putJson("/api/club/sessions/{$this->id}/attendance", ['entries' => [
        ['athlete_id' => $this->budi->id, 'status' => 'present'],
    ]])->assertOk();

    $this->deleteJson("/api/club/sessions/{$this->id}")->assertNoContent();

    expect(ClubSession::count())->toBe(0)->and(ClubSessionAttendance::count())->toBe(0);
});

it('returns 409 instead of deleting a pertemuan that still has scores linked', function () {
    $this->postJson('/api/club/sessions', createSession($this->id))->assertOk();

    Sanctum::actingAs($this->budi->user);
    $sessionId = (string) Str::uuid7();
    $this->postJson('/api/sync/training-sessions', sessionPayload($sessionId, (string) Str::uuid7(), 1, clubSessionId: $this->id))->assertOk();

    Sanctum::actingAs($this->coach);
    $this->deleteJson("/api/club/sessions/{$this->id}")->assertStatus(409)->assertJsonStructure(['message']);

    expect(ClubSession::count())->toBe(1)->and(TrainingSession::count())->toBe(1);

    // Unlinking first is what the coach has to do.
    Sanctum::actingAs($this->budi->user);
    $this->postJson('/api/sync/training-sessions', sessionPayload($sessionId, (string) Str::uuid7(), 1))->assertOk();

    Sanctum::actingAs($this->coach);
    $this->deleteJson("/api/club/sessions/{$this->id}")->assertNoContent();
    expect(TrainingSession::count())->toBe(1);
});

it('rejects syncing a club_session_id of another club or an unknown one', function () {
    $this->postJson('/api/club/sessions', createSession($this->id))->assertOk();
    $foreign = makeAthlete($this->clubB->id);

    Sanctum::actingAs($foreign->user);
    $this->postJson('/api/sync/training-sessions', sessionPayload((string) Str::uuid7(), (string) Str::uuid7(), 1, clubSessionId: $this->id))
        ->assertUnprocessable()->assertJsonValidationErrors('sessions.0.club_session_id');

    Sanctum::actingAs($this->budi->user);
    $this->postJson('/api/sync/training-sessions', sessionPayload((string) Str::uuid7(), (string) Str::uuid7(), 1, clubSessionId: (string) Str::uuid7()))
        ->assertUnprocessable()->assertJsonValidationErrors('sessions.0.club_session_id');
});

it('returns the club_session_id on pull', function () {
    $this->postJson('/api/club/sessions', createSession($this->id))->assertOk();

    Sanctum::actingAs($this->budi->user);
    $sessionId = (string) Str::uuid7();
    $this->postJson('/api/sync/training-sessions', sessionPayload($sessionId, (string) Str::uuid7(), 1, clubSessionId: $this->id))->assertOk();

    $this->getJson('/api/training-sessions')->assertOk()->assertJsonPath('data.0.club_session_id', $this->id);
});

it('lets an athlete read their own pertemuan list read-only', function () {
    $this->postJson('/api/club/sessions', createSession($this->id, ['round_template_code' => 'horsebow_20m_10ring']))->assertOk();
    $this->putJson("/api/club/sessions/{$this->id}/attendance", ['entries' => [
        ['athlete_id' => $this->budi->id, 'status' => 'late', 'coach_note' => 'Terlambat 10 menit'],
    ]])->assertOk();

    Sanctum::actingAs($this->budi->user);
    $sessionId = (string) Str::uuid7();
    $this->postJson('/api/sync/training-sessions', sessionPayload($sessionId, (string) Str::uuid7(), 1, clubSessionId: $this->id))->assertOk();

    $this->getJson('/api/my/club-sessions')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0', [
            'id' => $this->id, 'date' => '2026-11-28', 'title' => 'Latihan Rutin', 'note' => null,
            'round_template_code' => 'horsebow_20m_10ring', 'leaderboard_enabled' => false, 'my_status' => 'late',
            'my_round_template_code' => 'horsebow_20m_10ring', 'my_coach_note' => 'Terlambat 10 menit',
            'my_training_session_id' => $sessionId,
        ]);

    // No attendance row of their own yet: the default fills in.
    Sanctum::actingAs($this->sari->user);
    $this->getJson('/api/my/club-sessions')->assertOk()
        ->assertJsonPath('data.0.my_status', 'absent')
        ->assertJsonPath('data.0.my_coach_note', null)
        ->assertJsonPath('data.0.my_training_session_id', null);
});

it('shows an athlete nothing from another club', function () {
    $this->postJson('/api/club/sessions', createSession($this->id))->assertOk();

    Sanctum::actingAs(makeAthlete($this->clubB->id)->user);
    $this->getJson('/api/my/club-sessions')->assertOk()->assertJsonCount(0, 'data');
});

it('forbids an athlete and an admin without a club from every coach endpoint', function (string $role) {
    $session = ClubSession::create(['id' => $this->id, 'club_id' => $this->clubA->id, 'date' => '2026-11-28']);
    Sanctum::actingAs($role === 'athlete' ? $this->budi->user : staff($role, $this->clubA));

    $this->getJson('/api/club/sessions')->assertForbidden();
    $this->postJson('/api/club/sessions', createSession((string) Str::uuid7()))->assertForbidden();
    $this->getJson("/api/club/sessions/{$session->id}")->assertForbidden();
    $this->patchJson("/api/club/sessions/{$session->id}", ['title' => 'x'])->assertForbidden();
    $this->deleteJson("/api/club/sessions/{$session->id}")->assertForbidden();
    $this->putJson("/api/club/sessions/{$session->id}/attendance", ['entries' => []])->assertForbidden();
})->with(['athlete', 'admin']);

it('forbids staff from touching a pertemuan of another club', function () {
    $foreign = ClubSession::create(['id' => $this->id, 'club_id' => $this->clubB->id, 'date' => '2026-11-28']);

    $this->getJson("/api/club/sessions/{$foreign->id}")->assertForbidden();
    $this->patchJson("/api/club/sessions/{$foreign->id}", ['title' => 'x'])->assertForbidden();
    $this->deleteJson("/api/club/sessions/{$foreign->id}")->assertForbidden();
    $this->putJson("/api/club/sessions/{$foreign->id}/attendance", ['entries' => []])->assertForbidden();
    $this->postJson('/api/club/sessions', createSession($foreign->id))->assertForbidden();

    $this->getJson('/api/club/sessions')->assertOk()->assertJsonCount(0, 'data');
});

it('forbids a coach without a club', function () {
    Sanctum::actingAs(tap(staff('coach', $this->clubA), fn ($user) => $user->update(['club_id' => null])));

    $this->getJson('/api/club/sessions')->assertForbidden();
});

it('invites some athletes only (AR-005)', function () {
    $outsider = makeAthlete($this->clubB->id);

    $this->postJson('/api/club/sessions', createSession($this->id, ['invited_athlete_ids' => [$this->sari->id]]))
        ->assertOk()
        ->assertJsonPath('data.invited_athlete_ids', [$this->sari->id])
        ->assertJsonCount(1, 'data.attendance')
        ->assertJsonPath('data.attendance.0.athlete_id', $this->sari->id);

    $this->putJson("/api/club/sessions/{$this->id}/attendance", ['entries' => [
        ['athlete_id' => $this->budi->id, 'status' => 'present'],
    ]])->assertUnprocessable();
    $this->patchJson("/api/club/sessions/{$this->id}", ['invited_athlete_ids' => [$outsider->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('invited_athlete_ids');

    // Only the invitee sees it.
    Sanctum::actingAs($this->budi->user);
    $this->getJson('/api/my/club-sessions?from=2026-11-01&to=2026-11-30')->assertJsonCount(0, 'data');
    Sanctum::actingAs($this->sari->user);
    $this->getJson('/api/my/club-sessions?from=2026-11-01&to=2026-11-30')->assertJsonCount(1, 'data');

    // Clearing the list opens it to the whole club again; leaving the key out keeps it.
    Sanctum::actingAs($this->coach);
    $this->patchJson("/api/club/sessions/{$this->id}", ['title' => 'Ganti judul'])
        ->assertJsonPath('data.invited_athlete_ids', [$this->sari->id]);
    $this->patchJson("/api/club/sessions/{$this->id}", ['invited_athlete_ids' => null])
        ->assertJsonPath('data.invited_athlete_ids', [])
        ->assertJsonCount(2, 'data.attendance');
});

it('gives athletes of one pertemuan different distances (AR-067)', function () {
    $this->postJson('/api/club/sessions', createSession($this->id, [
        'round_template_code' => 'horsebow_10m',
        'athlete_templates' => [['athlete_id' => $this->sari->id, 'round_template_code' => 'horsebow_20m']],
    ]))->assertOk()
        ->assertJsonPath('data.invited_athlete_ids', [], 'a distance does not make it invite-only')
        ->assertJsonPath('data.athlete_templates', [['athlete_id' => $this->sari->id, 'round_template_code' => 'horsebow_20m']])
        ->assertJsonPath('data.attendance.0.round_template_code', 'horsebow_10m') // Budi: default
        ->assertJsonPath('data.attendance.0.assigned', false)
        ->assertJsonPath('data.attendance.1.round_template_code', 'horsebow_20m') // Sari: own
        ->assertJsonPath('data.attendance.1.assigned', true);

    // Sari starts at 20 m, then moves to 10 m: both sessions are listed, each on its own scale.
    $at20 = makeSession($this->sari, '2026-11-28', [['5', '4']], 'horsebow_20m');
    $at10 = makeSession($this->sari, '2026-11-28', [['5', '5', '3']], 'horsebow_10m');
    $at20->update(['club_session_id' => $this->id]);
    $this->travel(1)->seconds();
    $at10->update(['club_session_id' => $this->id, 'created_at' => now()]);

    $this->getJson("/api/club/sessions/{$this->id}")
        ->assertJsonPath('data.attendance.1.sessions', [
            ['training_session_id' => $at20->id, 'round_template_code' => 'horsebow_20m', 'total' => 9, 'arrows' => 2, 'score_pct' => 90],
            ['training_session_id' => $at10->id, 'round_template_code' => 'horsebow_10m', 'total' => 13, 'arrows' => 3, 'score_pct' => 86.7],
        ])
        ->assertJsonPath('data.attendance.1.training_session_id', $at10->id);

    // The athlete sees the distance meant for them.
    Sanctum::actingAs($this->sari->user);
    $this->getJson('/api/my/club-sessions?from=2026-11-01&to=2026-11-30')->assertJsonPath('data.0.my_round_template_code', 'horsebow_20m');
    Sanctum::actingAs($this->budi->user);
    $this->getJson('/api/my/club-sessions?from=2026-11-01&to=2026-11-30')->assertJsonPath('data.0.my_round_template_code', 'horsebow_10m');

    // Validation: members only, catalog templates only; leaving the key out keeps the list, [] clears it.
    Sanctum::actingAs($this->coach);
    $outsider = makeAthlete($this->clubB->id);
    $this->patchJson("/api/club/sessions/{$this->id}", ['athlete_templates' => [['athlete_id' => $outsider->id, 'round_template_code' => 'horsebow_20m']]])
        ->assertUnprocessable();
    $this->patchJson("/api/club/sessions/{$this->id}", ['athlete_templates' => [['athlete_id' => $this->budi->id, 'round_template_code' => 'nope']]])
        ->assertUnprocessable();
    $this->patchJson("/api/club/sessions/{$this->id}", ['title' => 'x'])->assertJsonCount(1, 'data.athlete_templates');
    $this->patchJson("/api/club/sessions/{$this->id}", ['athlete_templates' => []])->assertJsonCount(0, 'data.athlete_templates');
});
