<?php

use App\Models\End;
use App\Models\ScoreAuditLog;
use Database\Seeders\ScoringDataSeeder;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function arrowPayload(array $labels): array
{
    return array_map(fn ($label, $i) => [
        'id' => (string) Str::uuid7(), 'idx' => $i, 'label' => $label, 'x' => null, 'y' => null,
    ], $labels, array_keys($labels));
}

beforeEach(function () {
    $this->seed(ScoringDataSeeder::class);
    $this->athlete = makeAthlete();
    $this->sessionId = (string) Str::uuid7();
    $this->endId = (string) Str::uuid7();
    Sanctum::actingAs($this->athlete->user);

    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 3))->assertOk();
    $this->url = "/api/sync/ends/{$this->endId}/resolve";
});

it('returns the server end alongside every conflict', function () {
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 2, ['1']))->assertOk()
        ->assertJsonPath('accepted_end_ids', [])
        ->assertJsonPath('conflicts.0.end_id', $this->endId)
        ->assertJsonPath('conflicts.0.server_version', 3)
        ->assertJsonPath('conflicts.0.server_end.id', $this->endId)
        ->assertJsonPath('conflicts.0.server_end.number', 1)
        ->assertJsonPath('conflicts.0.server_end.version', 3)
        ->assertJsonPath('conflicts.0.server_end.locked_at', null)
        ->assertJsonPath('conflicts.0.server_end.arrows.*.label', ['X', '9', 'M'])
        ->assertJsonStructure(['conflicts' => [['server_end' => ['arrows' => [['id', 'idx', 'label', 'value', 'is_x', 'x', 'y']]]]]]);
});

it('keeps the local arrows, bumps the version and logs the reason', function () {
    $this->postJson($this->url, [
        'strategy' => 'keep_local',
        'reason' => 'Salah input, dikoreksi pelatih',
        'arrows' => arrowPayload(['10', '10', '8']),
    ])->assertOk()
        ->assertJsonPath('data.id', $this->endId)
        ->assertJsonPath('data.number', 1)
        ->assertJsonPath('data.version', 4)
        ->assertJsonPath('data.locked_at', null)
        ->assertJsonPath('data.arrows.*.label', ['10', '10', '8'])
        ->assertJsonPath('data.arrows.*.value', [10, 10, 8]);

    $log = ScoreAuditLog::where('action', 'conflict_resolved')->sole();
    expect($log->source)->toBe('api')
        ->and($log->reason)->toBe('Salah input, dikoreksi pelatih')
        ->and(array_column($log->old_value['arrows'], 'label'))->toBe(['X', '9', 'M'])
        ->and(array_column($log->new_value['arrows'], 'label'))->toBe(['10', '10', '8'])
        ->and($log->new_value['version'])->toBe(4);
});

it('keeps the server arrows untouched and still logs the decision', function () {
    $this->postJson($this->url, ['strategy' => 'keep_server'])->assertOk()
        ->assertJsonPath('data.version', 3)
        ->assertJsonPath('data.arrows.*.label', ['X', '9', 'M']);

    $log = ScoreAuditLog::where('action', 'conflict_resolved')->sole();
    expect($log->reason)->toBeNull()
        ->and($log->old_value)->toBe($log->new_value)
        ->and(array_column($log->new_value['arrows'], 'label'))->toBe(['X', '9', 'M']);
});

it('rejects a body that does not match the strategy', function (array $body, string $field) {
    $this->postJson($this->url, $body)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'keep_local without arrows' => [['strategy' => 'keep_local', 'reason' => 'x'], 'arrows'],
    'keep_local without a reason' => [['strategy' => 'keep_local', 'arrows' => []], 'reason'],
    'keep_server with arrows' => [['strategy' => 'keep_server', 'arrows' => []], 'arrows'],
    'an unknown strategy' => [['strategy' => 'merge'], 'strategy'],
]);

it('rejects a reason longer than 500 characters', function () {
    $this->postJson($this->url, [
        'strategy' => 'keep_local', 'reason' => str_repeat('a', 501), 'arrows' => arrowPayload(['10']),
    ])->assertUnprocessable()->assertJsonValidationErrors('reason');
});

it('rejects a label outside the scoring profile', function () {
    $this->postJson($this->url, [
        'strategy' => 'keep_local', 'reason' => 'x', 'arrows' => arrowPayload(['11']),
    ])->assertUnprocessable()->assertJsonValidationErrors('arrows.0.label');

    expect(End::find($this->endId)->version)->toBe(3);
});

it('returns 409 for a locked end and changes nothing', function (string $strategy) {
    End::where('id', $this->endId)->update(['locked_at' => now()]);

    $body = ['strategy' => $strategy, 'reason' => 'x'] + ($strategy === 'keep_local' ? ['arrows' => arrowPayload(['10'])] : []);

    $this->postJson($this->url, $body)
        ->assertStatus(409)
        ->assertJsonStructure(['message']);

    expect(End::find($this->endId)->version)->toBe(3)
        ->and(End::find($this->endId)->arrows->pluck('label')->all())->toBe(['X', '9', 'M'])
        ->and(ScoreAuditLog::where('action', 'conflict_resolved')->count())->toBe(0);
})->with(['keep_local', 'keep_server']);

it('forbids resolving an end that belongs to another athlete', function () {
    Sanctum::actingAs(makeAthlete()->user);

    $this->postJson($this->url, ['strategy' => 'keep_local', 'reason' => 'x', 'arrows' => arrowPayload(['10'])])
        ->assertForbidden();

    expect(End::find($this->endId)->arrows->pluck('label')->all())->toBe(['X', '9', 'M'])
        ->and(ScoreAuditLog::where('action', 'conflict_resolved')->count())->toBe(0);
});

it('returns 404 for an unknown end', function () {
    $this->postJson('/api/sync/ends/'.Str::uuid7().'/resolve', ['strategy' => 'keep_server'])->assertNotFound();
});
