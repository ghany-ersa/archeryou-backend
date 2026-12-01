<?php

use App\Models\Club;
use Database\Seeders\ScoringDataSeeder;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-11-30 08:00:00');
    $this->seed(ScoringDataSeeder::class);
    $this->clubA = Club::create(['name' => 'Klub A']);
    $this->clubB = Club::create(['name' => 'Klub B']);
    clubTemplate($this->clubA, 'a_18m');
    clubTemplate($this->clubB, 'b_18m');
    $this->athlete = makeAthlete($this->clubA->id);
});

it('scopes the catalog to global and own club items', function (string $who) {
    Sanctum::actingAs($who === 'athlete' ? $this->athlete->user : staff('coach', $this->clubA));

    $templates = $this->getJson('/api/round-templates')->assertOk()->json('data.*.code');
    $profiles = $this->getJson('/api/scoring-profiles')->assertOk()->json('data.*.code');

    expect($templates)->toContain('wa_720_70m', 'a_18m')->not->toContain('b_18m')
        ->and($profiles)->toContain('wa_10ring', 'a_18m_face')->not->toContain('b_18m_face');
})->with(['athlete', 'coach']);

it('returns only global catalog items for users without a club', function () {
    Sanctum::actingAs(makeAthlete()->user);

    expect($this->getJson('/api/round-templates')->json('data.*.code'))->not->toContain('a_18m', 'b_18m');
});

it('rejects syncing a template outside the user catalog', function () {
    Sanctum::actingAs($this->athlete->user);
    $url = '/api/sync/training-sessions';

    $this->postJson($url, sessionPayload((string) Str::uuid7(), (string) Str::uuid7(), 1, ['5', 'M'], template: 'b_18m'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sessions.0.round_template_code');

    $this->postJson($url, sessionPayload((string) Str::uuid7(), (string) Str::uuid7(), 1, ['5', 'M'], template: 'a_18m'))
        ->assertOk();
});

it('lets coaches and club admins read their club athletes', function (string $role) {
    Sanctum::actingAs($this->athlete->user);
    $sessionId = (string) Str::uuid7();
    $this->postJson('/api/sync/training-sessions', sessionPayload($sessionId, (string) Str::uuid7(), 1))->assertOk();
    makeAthlete($this->clubB->id);

    Sanctum::actingAs(staff($role, $this->clubA));
    $this->getJson('/api/club/athletes')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0', [
            'id' => $this->athlete->id, 'name' => $this->athlete->name, 'gender' => 'F', 'birth_year' => 2009,
            'division' => 'Recurve', 'sessions_count' => 1, 'division_code' => 'recurve',
            'age' => 17, 'age_class_code' => 'u18', 'last_session_date' => '2026-11-30',
        ]);

    $this->getJson("/api/club/athletes/{$this->athlete->id}/training-sessions")->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $sessionId)
        ->assertJsonPath('data.0.round_template_code', 'wa_720_70m')
        ->assertJsonPath('data.0.ends.0.arrows.0.label', 'X');
})->with(['coach', 'club_admin']);

it('leaves deleted sessions out of the club roster counts', function () {
    makeSession($this->athlete, '2026-11-01', [['9']]);
    makeSession($this->athlete, '2026-11-30', [['9']])->delete();

    Sanctum::actingAs(staff('coach', $this->clubA));
    $this->getJson('/api/club/athletes')->assertOk()
        ->assertJsonPath('data.0.sessions_count', 1)
        ->assertJsonPath('data.0.last_session_date', '2026-11-01');
});

it('forbids coaches from reading athletes of another club', function () {
    $other = makeAthlete($this->clubB->id);
    Sanctum::actingAs(staff('coach', $this->clubA));

    $this->getJson("/api/club/athletes/{$other->id}/training-sessions")->assertForbidden();
});

it('forbids non-staff roles from club endpoints', function (string $role) {
    $user = $role === 'athlete' ? $this->athlete->user : staff($role, $this->clubA);
    Sanctum::actingAs($user);

    $this->getJson('/api/club/athletes')->assertForbidden();
    $this->getJson("/api/club/athletes/{$this->athlete->id}/training-sessions")->assertForbidden();
})->with(['athlete', 'admin']);
