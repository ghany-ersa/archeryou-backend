<?php

use App\Models\Club;
use App\Models\RoundTemplate;
use App\Models\TargetFace;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    seedCatalog();
    $this->athlete = makeAthlete();
    Sanctum::actingAs($this->athlete->user);
});

function plan(array $overrides = []): array
{
    return ['distance_m' => 20, 'ends' => 10, 'arrows_per_end' => 3, 'target_face_code' => 'face1_10', ...$overrides];
}

it('maps every seeded target face to the profile that scores it (AR-043)', function () {
    expect(TargetFace::with('scoringProfile')->get()->mapWithKeys(fn ($f) => [$f->code => $f->scoringProfile?->code])->all())
        ->toBe(['face1_5' => 'face1_5', 'face1_10' => 'face1_10']);

    $this->getJson('/api/master-data')
        ->assertJsonPath('data.target_faces.0.scoring_profile_code', 'face1_10')
        ->assertJsonPath('data.target_faces.0.drawable', true);
});

it('creates a plan whose profile follows the target face', function () {
    $this->postJson('/api/my/round-templates', plan())
        ->assertCreated()
        ->assertJsonPath('data.name', '20 m · 10×3 · 40 cm (Skor 1–10)')
        ->assertJsonPath('data.scoring_profile_code', 'face1_10')
        ->assertJsonPath('data.target_face_code', 'face1_10')
        ->assertJsonPath('data.face_cm', 40)
        ->assertJsonPath('data.verified', false)
        ->assertJsonPath('data.owner', 'me')
        ->assertJsonPath('data.sessions_count', 0);

    $this->postJson('/api/my/round-templates', plan(['name' => '  Latihan pagi  ']))
        ->assertCreated()->assertJsonPath('data.name', 'Latihan pagi');
    expect(RoundTemplate::whereNotNull('user_id')->pluck('code')->all())->each->toStartWith('my-');
});

it('validates the form limits and the target face', function () {
    $this->postJson('/api/my/round-templates', plan(['distance_m' => 0, 'ends' => 37, 'arrows_per_end' => 13]))
        ->assertUnprocessable()->assertJsonValidationErrors(['distance_m', 'ends', 'arrows_per_end']);
    $this->postJson('/api/my/round-templates', plan(['target_face_code' => 'nope']))
        ->assertUnprocessable()->assertJsonValidationErrors('target_face_code');

    TargetFace::create(['code' => 'field', 'name' => 'Field', 'size_cm' => 80, 'shape' => 'field']);
    $this->postJson('/api/my/round-templates', plan(['target_face_code' => 'field']))
        ->assertUnprocessable()->assertJsonValidationErrors('target_face_code');

    $this->postJson('/api/my/round-templates', plan(['distance_m' => 1, 'ends' => 1, 'arrows_per_end' => 1]))->assertCreated();
    $this->postJson('/api/my/round-templates', plan(['distance_m' => 90, 'ends' => 36, 'arrows_per_end' => 12]))->assertCreated();
});

it('keeps plans private and out of the shared catalog', function () {
    $code = $this->postJson('/api/my/round-templates', plan())->json('data.code');

    $this->getJson('/api/round-templates')->assertOk()->assertJsonMissing(['code' => $code]);

    $club = Club::create(['name' => 'Klub']);
    Sanctum::actingAs(makeAthlete($club->id)->user);
    $this->getJson('/api/my/round-templates')->assertJsonCount(0, 'data');
    $this->patchJson("/api/my/round-templates/$code", plan())->assertNotFound();
    $this->postJson('/api/training-sessions', ['id' => (string) Str::uuid7(), 'round_template_code' => $code, 'date' => '2026-12-07'])
        ->assertUnprocessable();

    Sanctum::actingAs(staff('coach', $club));
    $this->postJson('/api/club/sessions', ['id' => (string) Str::uuid7(), 'date' => '2026-12-07', 'round_template_code' => $code])
        ->assertUnprocessable();
});

it('starts a session with a plan and scores it with the plan rules', function () {
    $code = $this->postJson('/api/my/round-templates', plan(['ends' => 2, 'arrows_per_end' => 3]))->json('data.code');
    $id = (string) Str::uuid7();

    $this->postJson('/api/training-sessions', ['id' => $id, 'round_template_code' => $code, 'date' => '2026-12-07'])
        ->assertCreated()->assertJsonPath('data.round_template_code', $code);
    $this->putJson("/api/training-sessions/$id/ends/1", ['base_version' => 0, 'arrows' => [
        ['idx' => 0, 'label' => 'X'], ['idx' => 1, 'label' => '7'], ['idx' => 2, 'label' => '9'],
    ]])->assertCreated();
    $this->putJson("/api/training-sessions/$id/ends/3", ['base_version' => 0, 'arrows' => []])->assertUnprocessable();

    $this->getJson('/api/my/round-templates')->assertJsonPath('data.0.sessions_count', 1);
});

it('locks a used plan, duplicates it, and archives without breaking old sessions', function () {
    $code = $this->postJson('/api/my/round-templates', plan())->json('data.code');
    $this->patchJson("/api/my/round-templates/$code", plan(['distance_m' => 30]))
        ->assertOk()->assertJsonPath('data.distance_m', 30);

    $id = (string) Str::uuid7();
    $this->postJson('/api/training-sessions', ['id' => $id, 'round_template_code' => $code, 'date' => '2026-12-07'])->assertCreated();
    $this->patchJson("/api/my/round-templates/$code", plan(['distance_m' => 50]))->assertConflict();

    $copy = $this->postJson("/api/my/round-templates/$code/duplicate")
        ->assertCreated()->assertJsonPath('data.distance_m', 30)->assertJsonPath('data.sessions_count', 0)->json('data');
    expect($copy['code'])->not->toBe($code)->and($copy['name'])->toEndWith('(salinan)');

    $this->deleteJson("/api/my/round-templates/$code")->assertNoContent();
    $this->getJson('/api/my/round-templates')->assertJsonPath('data.1.code', $code)->assertJsonPath('data.1.archived', true);
    $this->getJson("/api/training-sessions/$id")->assertOk()->assertJsonPath('data.round_template_code', $code);
    $this->postJson('/api/training-sessions', ['id' => (string) Str::uuid7(), 'round_template_code' => $code, 'date' => '2026-12-07'])
        ->assertUnprocessable();
});

it('caps active plans', function () {
    foreach (range(1, 50) as $i) {
        RoundTemplate::create([
            'code' => "my-cap$i", 'name' => "P$i", 'user_id' => $this->athlete->user_id,
            'scoring_profile_id' => TargetFace::where('code', 'face1_5')->value('scoring_profile_id'),
            'face_cm' => 40, 'distance_m' => 10, 'arrows_per_end' => 3, 'ends' => 3,
        ]);
    }
    $this->postJson('/api/my/round-templates', plan())->assertUnprocessable();
    $this->deleteJson('/api/my/round-templates/my-cap1')->assertNoContent();
    $this->postJson('/api/my/round-templates', plan())->assertCreated();
});
