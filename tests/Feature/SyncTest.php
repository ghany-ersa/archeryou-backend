<?php

use App\Http\Controllers\Api\TrainingSessionController;
use Database\Seeders\ScoringDataSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function dbState(): array
{
    return collect(['training_sessions', 'ends', 'arrows'])
        ->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all()])
        ->all();
}

beforeEach(function () {
    $this->seed(ScoringDataSeeder::class);
    $this->athlete = makeAthlete();
    Sanctum::actingAs($this->athlete->user);
    $this->sessionId = (string) Str::uuid7();
    $this->endId = (string) Str::uuid7();
});

it('lists scoring profiles and round templates', function () {
    $this->getJson('/api/scoring-profiles')->assertOk()
        ->assertJsonPath('data.0.code', 'wa_10ring')
        ->assertJsonStructure(['data' => [['code', 'name', 'verified', 'drawable', 'zones']]]);
    $this->getJson('/api/round-templates')->assertOk()
        ->assertJsonPath('data.0.scoring_profile_code', 'wa_10ring');
});

it('syncs idempotently and derives arrow values from the profile', function () {
    $payload = sessionPayload($this->sessionId, $this->endId, 1);

    $this->postJson('/api/sync/training-sessions', $payload)->assertOk()
        ->assertJson(['accepted_end_ids' => [$this->endId], 'conflicts' => []]);
    $state = dbState();

    $this->travel(5)->minutes();
    $this->postJson('/api/sync/training-sessions', $payload)->assertOk();

    expect(dbState())->toBe($state)
        ->and(collect($state['arrows'])->sortBy('idx')->pluck('value')->all())->toBe([10, 9, 0])
        ->and($state['training_sessions'][0]['athlete_id'])->toBe($this->athlete->id);
});

it('reports conflicts for lower or equal versions and replaces arrows on higher', function () {
    $url = '/api/sync/training-sessions';
    $this->postJson($url, sessionPayload($this->sessionId, $this->endId, 2))->assertOk();

    foreach ([1, 2] as $v) {
        $this->postJson($url, sessionPayload($this->sessionId, $this->endId, $v, ['1']))->assertOk()
            ->assertJson(['accepted_end_ids' => [], 'conflicts' => [['end_id' => $this->endId, 'server_version' => 2]]]);
    }
    expect(DB::table('arrows')->count())->toBe(3);

    $this->postJson($url, sessionPayload($this->sessionId, $this->endId, 3, ['10', '10']))->assertOk()
        ->assertJson(['accepted_end_ids' => [$this->endId], 'conflicts' => []]);
    expect(DB::table('arrows')->pluck('label')->all())->toBe(['10', '10'])
        ->and(DB::table('ends')->value('version'))->toBe(3);
});

it('reports conflict when the server end is locked', function () {
    $url = '/api/sync/training-sessions';
    $this->postJson($url, sessionPayload($this->sessionId, $this->endId, 1, lockedAt: '2026-11-30T10:00:00Z'))->assertOk()
        ->assertJson(['accepted_end_ids' => [$this->endId]]);

    $this->postJson($url, sessionPayload($this->sessionId, $this->endId, 5))->assertOk()
        ->assertJson(['accepted_end_ids' => [], 'conflicts' => [['end_id' => $this->endId, 'server_version' => 1]]]);
});

it('forbids syncing a session owned by another athlete', function () {
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 1))->assertOk();

    Sanctum::actingAs(makeAthlete()->user);
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, (string) Str::uuid7(), 1))
        ->assertForbidden();

    expect(DB::table('ends')->count())->toBe(1);
});

it('rejects labels not in the scoring profile', function () {
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 1, ['11']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sessions.0.ends.0.arrows.0.label');
});

it('pulls own sessions changed since updated_since', function () {
    $this->travelTo('2026-11-29 08:00:00');
    $old = (string) Str::uuid7();
    $this->postJson('/api/sync/training-sessions', sessionPayload($old, (string) Str::uuid7(), 1))->assertOk();

    $this->travelTo('2026-11-30 08:00:00');
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 1, lockedAt: '2026-11-30T08:00:00Z'))->assertOk();

    $other = makeAthlete();
    Sanctum::actingAs($other->user);
    $this->postJson('/api/sync/training-sessions', sessionPayload((string) Str::uuid7(), (string) Str::uuid7(), 1))->assertOk();

    Sanctum::actingAs($this->athlete->user);
    $this->getJson('/api/training-sessions?updated_since=2026-11-30T00:00:00Z')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->sessionId)
        ->assertJsonPath('data.0.round_template_code', 'wa_720_70m')
        ->assertJsonPath('data.0.date', '2026-11-30')
        ->assertJsonPath('data.0.ends.0.id', $this->endId)
        ->assertJsonPath('data.0.ends.0.locked_at', '2026-11-30T08:00:00Z')
        ->assertJsonPath('data.0.ends.0.arrows.0.label', 'X')
        ->assertJsonPath('data.0.ends.0.arrows.0.is_x', true);

    $this->getJson('/api/training-sessions')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonStructure(['server_time', 'data', 'deleted_ids']);
});

it('deletes a session and reports it as a tombstone on the next pull', function () {
    $url = "/api/training-sessions/{$this->sessionId}";
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 1))->assertOk();

    $this->travelTo('2026-11-30 09:00:00');
    $this->deleteJson($url)->assertNoContent();
    // Retrying an offline delete stays harmless and keeps the original tombstone.
    $this->travelTo('2026-11-30 10:00:00');
    $this->deleteJson($url)->assertNoContent();

    $this->getJson('/api/training-sessions')->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('deleted_ids', [$this->sessionId]);

    // A tombstone older than updated_since is already known to the device.
    $this->getJson('/api/training-sessions?updated_since=2026-11-30T09:30:00Z')->assertOk()
        ->assertJsonPath('deleted_ids', []);
});

it('does not resurrect a deleted session when a device pushes it again', function () {
    $payload = sessionPayload($this->sessionId, $this->endId, 1);
    $this->postJson('/api/sync/training-sessions', $payload)->assertOk();
    $this->deleteJson("/api/training-sessions/{$this->sessionId}")->assertNoContent();

    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 9, ['10']))
        ->assertOk()
        ->assertJson(['accepted_end_ids' => [], 'conflicts' => [], 'deleted_session_ids' => [$this->sessionId]]);

    expect(DB::table('ends')->value('version'))->toBe(1)
        ->and(DB::table('arrows')->count())->toBe(3);
});

it('forbids deleting a session of another athlete and 404s on an unknown id', function () {
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 1))->assertOk();

    Sanctum::actingAs(makeAthlete()->user);
    $this->deleteJson("/api/training-sessions/{$this->sessionId}")->assertForbidden();
    $this->deleteJson('/api/training-sessions/'.Str::uuid7())->assertNotFound();

    Sanctum::actingAs($this->athlete->user);
    $this->getJson('/api/training-sessions')->assertJsonCount(1, 'data');
});

it('rejects a payload with more sessions than the cap', function () {
    $sessions = collect(range(1, TrainingSessionController::MAX_SESSIONS + 1))
        ->map(fn () => sessionPayload((string) Str::uuid7(), (string) Str::uuid7(), 1)['sessions'][0])->all();

    $this->postJson('/api/sync/training-sessions', ['sessions' => $sessions])
        ->assertUnprocessable()->assertJsonValidationErrors('sessions');

    expect(DB::table('training_sessions')->count())->toBe(0);
});

it('rejects a payload with more ends than the cap', function () {
    $session = sessionPayload($this->sessionId, $this->endId, 1)['sessions'][0];
    $session['ends'] = collect(range(1, TrainingSessionController::MAX_ENDS + 1))
        ->map(fn ($n) => [...$session['ends'][0], 'id' => (string) Str::uuid7(), 'number' => $n])->all();

    $this->postJson('/api/sync/training-sessions', ['sessions' => [$session]])
        ->assertUnprocessable()->assertJsonValidationErrors('sessions');

    expect(DB::table('ends')->count())->toBe(0);
});

it('accepts a payload right at the end cap', function () {
    $session = sessionPayload($this->sessionId, $this->endId, 1)['sessions'][0];
    $session['ends'] = collect(range(1, TrainingSessionController::MAX_ENDS))
        ->map(fn ($n) => [
            'id' => (string) Str::uuid7(), 'number' => $n, 'version' => 1, 'locked_at' => null,
            'arrows' => [['id' => (string) Str::uuid7(), 'idx' => 0, 'label' => '9', 'x' => null, 'y' => null]],
        ])->all();

    $this->postJson('/api/sync/training-sessions', ['sessions' => [$session]])->assertOk();

    expect(DB::table('ends')->count())->toBe(TrainingSessionController::MAX_ENDS);
});

it('rate limits sync', function () {
    $payload = sessionPayload($this->sessionId, $this->endId, 1);

    for ($i = 0; $i < 30; $i++) {
        $this->postJson('/api/sync/training-sessions', $payload)->assertOk();
    }

    $this->postJson('/api/sync/training-sessions', $payload)->assertStatus(429);
});
