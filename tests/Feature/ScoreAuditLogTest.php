<?php

use App\Models\Club;
use App\Models\ScoreAuditLog;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    seedCatalog();
    $this->club = Club::create(['name' => 'Klub A']);
    $this->athlete = makeAthlete($this->club->id);
    $this->sessionId = (string) Str::uuid7();
    $this->endId = (string) Str::uuid7();
    Sanctum::actingAs($this->athlete->user);
});

it('logs the first sync of an end as created with no old value', function () {
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 1))->assertOk();

    $log = ScoreAuditLog::sole();
    expect($log->only('end_id', 'action', 'source', 'reason'))
        ->toBe(['end_id' => $this->endId, 'action' => 'created', 'source' => 'sync', 'reason' => null])
        ->and($log->user_id)->toBe($this->athlete->user_id)
        ->and($log->old_value)->toBeNull()
        ->and($log->new_value)->toBe([
            'version' => 1,
            'locked_at' => null,
            'arrows' => [
                ['idx' => 0, 'label' => 'X', 'value' => 10, 'is_x' => true],
                ['idx' => 1, 'label' => '9', 'value' => 9, 'is_x' => false],
                ['idx' => 2, 'label' => 'M', 'value' => 0, 'is_x' => false],
            ],
        ]);
});

it('logs a changed end as updated, keeping the previous arrows', function () {
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 1))->assertOk();
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 2, ['10', '8']))->assertOk();

    $log = ScoreAuditLog::where('action', 'updated')->sole();
    expect(ScoreAuditLog::count())->toBe(2)
        ->and(array_column($log->old_value['arrows'], 'label'))->toBe(['X', '9', 'M'])
        ->and(array_column($log->new_value['arrows'], 'label'))->toBe(['10', '8'])
        ->and($log->new_value['version'])->toBe(2);
});

it('writes no log when a re-sync carries the same arrows', function () {
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 1))->assertOk();

    // Same arrows, higher version: the end is accepted but nothing about the score changed.
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 2))
        ->assertOk()
        ->assertJsonPath('accepted_end_ids', [$this->endId]);

    expect(ScoreAuditLog::count())->toBe(1)
        ->and(ScoreAuditLog::sole()->action)->toBe('created');
});

it('writes no log when an identical payload is replayed', function () {
    $payload = sessionPayload($this->sessionId, $this->endId, 1);

    $this->postJson('/api/sync/training-sessions', $payload)->assertOk();
    $this->postJson('/api/sync/training-sessions', $payload)->assertOk();

    expect(ScoreAuditLog::count())->toBe(1);
});

it('logs a plot-only change, because the arrow order is part of the score', function () {
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 1))->assertOk();
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 2, ['9', 'X', 'M']))->assertOk();

    expect(ScoreAuditLog::count())->toBe(2);
});

it('lets club staff read the audit trail of their athlete', function (string $role) {
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 1))->assertOk();
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 2, ['10']))->assertOk();

    Sanctum::actingAs(staff($role, $this->club));
    $this->getJson("/api/club/athletes/{$this->athlete->id}/audit-logs")->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data' => [['end_id', 'action', 'source', 'reason', 'user_name', 'created_at', 'old_value', 'new_value']]])
        // Newest first.
        ->assertJsonPath('data.0.action', 'updated')
        ->assertJsonPath('data.1.action', 'created')
        ->assertJsonPath('data.0.user_name', $this->athlete->user->name)
        ->assertJsonPath('data.0.end_id', $this->endId);
})->with(['coach', 'club_admin']);

it('forbids reading the audit trail of another club or as a non-staff role', function () {
    $other = Club::create(['name' => 'Klub B']);
    $outsider = makeAthlete($other->id);

    Sanctum::actingAs(staff('coach', $this->club));
    $this->getJson("/api/club/athletes/{$outsider->id}/audit-logs")->assertForbidden();

    Sanctum::actingAs($this->athlete->user);
    $this->getJson("/api/club/athletes/{$this->athlete->id}/audit-logs")->assertForbidden();
});

it('never updates a log row', function () {
    $this->postJson('/api/sync/training-sessions', sessionPayload($this->sessionId, $this->endId, 1))->assertOk();

    expect(ScoreAuditLog::sole()->getAttributes())->not->toHaveKey('updated_at');
});

it('keeps a deleted end in the coach audit trail', function () {
    $id = (string) Str::uuid7();
    $this->postJson('/api/training-sessions', ['id' => $id, 'round_template_code' => 'horsebow_20m_10ring', 'date' => '2026-12-06'])
        ->assertCreated();
    $this->putJson("/api/training-sessions/$id/ends/1", ['base_version' => 0, 'arrows' => [['idx' => 0, 'label' => '10']]]);
    $this->deleteJson("/api/training-sessions/$id/ends/1?base_version=1")->assertNoContent();

    Sanctum::actingAs(staff('coach', $this->club));
    $this->getJson("/api/club/athletes/{$this->athlete->id}/audit-logs")->assertOk()
        ->assertJsonPath('data.0.action', 'deleted')
        ->assertJsonPath('data.0.new_value', null)
        ->assertJsonPath('data.0.old_value.arrows.0.label', '10')
        ->assertJsonPath('data.1.action', 'created');
});
