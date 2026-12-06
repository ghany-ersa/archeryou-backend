<?php

use App\Models\End;
use App\Models\ScoreAuditLog;
use App\Models\TrainingSession;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function arrows(array $labels): array
{
    return array_map(fn ($label, $i) => ['idx' => $i, 'label' => $label], $labels, array_keys($labels));
}

beforeEach(function () {
    seedCatalog();
    $this->athlete = makeAthlete();
    Sanctum::actingAs($this->athlete->user);
    $this->id = (string) Str::uuid7();
    $this->body = ['id' => $this->id, 'round_template_code' => 'horsebow_20m_10ring', 'date' => '2026-12-01'];
});

it('creates a session once per client id', function () {
    $this->postJson('/api/training-sessions', $this->body)->assertCreated()
        ->assertJsonPath('data.id', $this->id)
        ->assertJsonPath('data.round_template_code', 'horsebow_20m_10ring')
        ->assertJsonPath('data.ends', []);

    // A retry after a lost response returns the same session instead of a duplicate.
    $this->postJson('/api/training-sessions', $this->body)->assertOk()->assertJsonPath('data.id', $this->id);

    expect(TrainingSession::count())->toBe(1)
        ->and(TrainingSession::first()->athlete_id)->toBe($this->athlete->id);
});

it('refuses ids of other athletes and of deleted sessions', function () {
    $other = makeSession(makeAthlete(), '2026-11-30', []);
    $this->postJson('/api/training-sessions', [...$this->body, 'id' => $other->id])->assertForbidden();

    $mine = makeSession($this->athlete, '2026-11-30', []);
    $mine->delete();
    $this->postJson('/api/training-sessions', [...$this->body, 'id' => $mine->id])->assertStatus(410);
});

it('validates the template against the catalog', function () {
    $this->postJson('/api/training-sessions', [...$this->body, 'round_template_code' => 'nope'])
        ->assertUnprocessable()->assertJsonValidationErrors('round_template_code');
});

it('shows only live sessions of the athlete', function () {
    $mine = makeSession($this->athlete, '2026-11-30', [['X', '9']]);
    $this->getJson("/api/training-sessions/{$mine->id}")->assertOk()
        ->assertJsonPath('data.ends.0.number', 1)
        ->assertJsonPath('data.ends.0.arrows.0.label', 'X');

    $other = makeSession(makeAthlete(), '2026-11-30', []);
    $this->getJson("/api/training-sessions/{$other->id}")->assertForbidden();

    $mine->delete();
    $this->getJson("/api/training-sessions/{$mine->id}")->assertNotFound();
});

it('creates an end with server-derived values and an audit entry', function () {
    $this->postJson('/api/training-sessions', $this->body)->assertCreated();

    $this->putJson("/api/training-sessions/{$this->id}/ends/1", ['base_version' => null, 'arrows' => arrows(['X', '9', 'M'])])
        ->assertCreated()
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.arrows.0.label', 'X')
        ->assertJsonPath('data.arrows.0.value', 10)
        ->assertJsonPath('data.arrows.0.is_x', true)
        ->assertJsonPath('data.arrows.2.value', 0);

    $log = ScoreAuditLog::sole();
    expect($log->action)->toBe('created')->and($log->source)->toBe('api')->and($log->user_id)->toBe($this->athlete->user_id);
});

it('treats a resent write as already applied', function () {
    $this->postJson('/api/training-sessions', $this->body);
    $put = ['base_version' => 0, 'arrows' => arrows(['10', '9'])];

    $this->putJson("/api/training-sessions/{$this->id}/ends/1", $put)->assertCreated();
    $this->putJson("/api/training-sessions/{$this->id}/ends/1", $put)->assertOk()->assertJsonPath('data.version', 1);

    expect(End::count())->toBe(1)->and(ScoreAuditLog::count())->toBe(1);
});

it('updates on the current version and refuses a stale one', function () {
    $this->postJson('/api/training-sessions', $this->body);
    $url = "/api/training-sessions/{$this->id}/ends/1";
    $this->putJson($url, ['base_version' => 0, 'arrows' => arrows(['10', '9'])])->assertCreated();

    $this->putJson($url, ['base_version' => 1, 'arrows' => arrows(['10', '10'])])->assertOk()
        ->assertJsonPath('data.version', 2);

    // Another device still holds version 1.
    $this->putJson($url, ['base_version' => 1, 'arrows' => arrows(['1', '1'])])->assertConflict()
        ->assertJsonPath('server_version', 2)
        ->assertJsonPath('server_end.arrows.1.label', '10');

    // A second "new" end with the same number is a conflict too, not a duplicate.
    $this->putJson($url, ['base_version' => 0, 'arrows' => arrows(['5'])])->assertConflict();

    expect(End::count())->toBe(1)
        ->and(End::first()->arrows()->pluck('label')->all())->toBe(['10', '10'])
        ->and(ScoreAuditLog::pluck('action')->all())->toBe(['created', 'updated']);
});

it('refuses writes to a locked end', function () {
    $this->postJson('/api/training-sessions', $this->body);
    $url = "/api/training-sessions/{$this->id}/ends/1";
    $this->putJson($url, ['base_version' => 0, 'arrows' => arrows(['10'])]);
    End::query()->update(['locked_at' => now()]);

    $this->putJson($url, ['base_version' => 1, 'arrows' => arrows(['9'])])->assertConflict()
        ->assertJsonPath('message', 'Rambahan sudah dikunci dan tidak bisa diubah.');
});

it('validates end number, labels and arrow count', function () {
    $this->postJson('/api/training-sessions', $this->body);
    $base = "/api/training-sessions/{$this->id}/ends";

    $this->putJson("$base/13", ['base_version' => 0, 'arrows' => arrows(['10'])])
        ->assertUnprocessable()->assertJsonValidationErrors('number');
    $this->putJson("$base/1", ['base_version' => 0, 'arrows' => arrows(['11'])])
        ->assertUnprocessable()->assertJsonValidationErrors('arrows.0.label');
    $this->putJson("$base/1", ['base_version' => 0, 'arrows' => arrows(array_fill(0, 13, '9'))])
        ->assertUnprocessable()->assertJsonValidationErrors('arrows');

    expect(End::count())->toBe(0);
});

it('rate limits writes at 60 per minute per user', function () {
    $this->postJson('/api/training-sessions', $this->body)->assertCreated();
    $put = ['base_version' => 0, 'arrows' => arrows(['10'])];

    // The session counts as one write; resent ends count too.
    for ($i = 0; $i < 59; $i++) {
        $this->putJson("/api/training-sessions/{$this->id}/ends/1", $put)->assertSuccessful();
    }

    $this->putJson("/api/training-sessions/{$this->id}/ends/1", $put)->assertStatus(429)->assertHeader('Retry-After');
    $this->getJson("/api/training-sessions/{$this->id}")->assertOk();
});

it('does not write ends into sessions of other athletes', function () {
    $other = makeSession(makeAthlete(), '2026-11-30', []);

    $this->putJson("/api/training-sessions/{$other->id}/ends/1", ['base_version' => 0, 'arrows' => arrows(['10'])])
        ->assertForbidden();
    expect(End::count())->toBe(0);
});

it('deletes an end on its current version and keeps the history', function () {
    $this->postJson('/api/training-sessions', $this->body);
    $url = "/api/training-sessions/{$this->id}/ends/1";
    $this->putJson($url, ['base_version' => 0, 'arrows' => arrows(['10', '9'])])->assertCreated();

    $this->deleteJson("$url?base_version=1")->assertNoContent();

    $this->getJson("/api/training-sessions/{$this->id}")->assertOk()->assertJsonPath('data.ends', []);
    $log = ScoreAuditLog::where('action', 'deleted')->sole();
    expect($log->old_value['arrows'])->toHaveCount(2)
        ->and($log->new_value)->toBeNull()
        ->and($log->source)->toBe('api')
        ->and($log->end?->trashed())->toBeTrue('the deleted end stays reachable from its audit row');

    // A retry after a lost response is harmless, and the number can be recorded again from scratch.
    $this->deleteJson("$url?base_version=1")->assertNoContent();
    expect(ScoreAuditLog::where('action', 'deleted')->count())->toBe(1);
    $this->putJson($url, ['base_version' => 0, 'arrows' => arrows(['9'])])->assertCreated()
        ->assertJsonPath('data.version', 1);
});

it('refuses to delete a stale, locked or foreign end', function () {
    $this->postJson('/api/training-sessions', $this->body);
    $url = "/api/training-sessions/{$this->id}/ends/1";
    $this->putJson($url, ['base_version' => 0, 'arrows' => arrows(['10'])]);
    $this->putJson($url, ['base_version' => 1, 'arrows' => arrows(['9'])]);

    // Another device still shows version 1.
    $this->deleteJson("$url?base_version=1")->assertConflict()
        ->assertJsonPath('server_version', 2)
        ->assertJsonPath('server_end.arrows.0.label', '9');
    $this->deleteJson($url)->assertUnprocessable()->assertJsonValidationErrors('base_version');

    End::query()->update(['locked_at' => now()]);
    $this->deleteJson("$url?base_version=2")->assertConflict()
        ->assertJsonPath('message', 'Rambahan sudah dikunci dan tidak bisa dihapus.');

    $other = makeSession(makeAthlete(), '2026-11-30', [['9']]);
    $this->deleteJson("/api/training-sessions/{$other->id}/ends/1?base_version=1")->assertForbidden();

    expect(End::count())->toBe(2)->and(End::onlyTrashed()->count())->toBe(0);
});

it('does not let the old bulk sync bring a deleted end back', function () {
    $this->postJson('/api/training-sessions', $this->body);
    $this->putJson("/api/training-sessions/{$this->id}/ends/1", ['base_version' => 0, 'arrows' => arrows(['10'])]);
    $end = End::sole();
    $this->deleteJson("/api/training-sessions/{$this->id}/ends/1?base_version=1")->assertNoContent();

    $payload = sessionPayload($this->id, $end->id, 5, ['9'], template: 'horsebow_20m_10ring');
    $payload['sessions'][0]['date'] = '2026-12-01';
    $this->postJson('/api/sync/training-sessions', $payload)->assertOk()
        ->assertJsonPath('accepted_end_ids', [])
        ->assertJsonPath('conflicts.0.end_id', $end->id)
        ->assertJsonPath('conflicts.0.server_end', null);

    expect(End::count())->toBe(0)->and(End::withTrashed()->sole()->version)->toBe(1);
});

it('lets the position decide the score when x/y are sent (AR-046)', function () {
    $this->postJson('/api/training-sessions', $this->body);
    $base = "/api/training-sessions/{$this->id}/ends";

    // Label matches the position (on the X/10 line counts as X), keypad arrows need no position.
    $this->putJson("$base/1", ['base_version' => 0, 'arrows' => [
        ['idx' => 0, 'label' => 'X', 'x' => 0.05, 'y' => 0],
        ['idx' => 1, 'label' => 'M', 'x' => 0.9, 'y' => 0.9],
        ['idx' => 2, 'label' => '7'],
    ]])->assertCreated();

    $this->putJson("$base/2", ['base_version' => 0, 'arrows' => [
        ['idx' => 0, 'label' => '10', 'x' => 0.3, 'y' => 0],
    ]])->assertUnprocessable()
        ->assertJsonPath('errors', ['arrows.0.label' => ['Nilai 10 tidak cocok dengan posisi panah (posisi itu bernilai 8).']]);

    $this->putJson("$base/2", ['base_version' => 0, 'arrows' => [['idx' => 0, 'label' => '8', 'x' => 0.3]]])
        ->assertUnprocessable()->assertJsonValidationErrors('arrows.0.y');
    $this->putJson("$base/2", ['base_version' => 0, 'arrows' => [['idx' => 0, 'label' => 'M', 'x' => 5, 'y' => 0]]])
        ->assertUnprocessable()->assertJsonValidationErrors('arrows.0.x');

    expect(End::count())->toBe(1);
});
