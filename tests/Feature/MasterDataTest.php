<?php

use App\Models\AgeClass;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Division;
use App\Models\RoundTemplate;
use App\Models\TargetFace;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\ScoringDataSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(ScoringDataSeeder::class);
});

it('serves divisions, age classes and target faces', function () {
    Sanctum::actingAs(makeAthlete()->user);

    $this->getJson('/api/master-data')->assertOk()
        ->assertJsonStructure(['data' => [
            'divisions' => [['code', 'name']],
            'age_classes' => [['code', 'name', 'min_age', 'max_age']],
            'target_faces' => [['code', 'name', 'size_cm', 'shape']],
        ]])
        ->assertJsonPath('data.divisions.0.code', 'recurve')
        ->assertJsonPath('data.age_classes.0', ['code' => 'u10', 'name' => 'U10', 'min_age' => null, 'max_age' => 10]);

    expect($this->getJson('/api/master-data')->json('data.target_faces.*.code'))
        ->toContain('wa122', 'wa80', 'wa60', 'wa40', 'wa_triple40', 'perdana40');
});

it('requires authentication for master data', function () {
    $this->getJson('/api/master-data')->assertUnauthorized();
});

it('is idempotent when the master data seeder runs again', function () {
    $this->seed(MasterDataSeeder::class);
    $this->seed(MasterDataSeeder::class);

    expect([Division::count(), AgeClass::count(), TargetFace::count()])->toBe([5, 7, 6]);
});

it('puts an athlete in the narrowest age class, bounds inclusive', function (int $age, ?string $code) {
    expect(AgeClass::forAge($age)?->code)->toBe($code);
})->with([
    'under the lowest bound' => [8, 'u10'],
    'on the U15 bound' => [15, 'u15'],
    'just past the U15 bound' => [16, 'u18'],
    'on the U21 bound' => [21, 'u21'],
    'past every upper bound falls back to the open class' => [30, 'umum'],
    'on the master lower bound' => [50, 'master50'],
    'well past the master lower bound' => [70, 'master50'],
]);

it('computes age by calendar year, so a U15 athlete moves up the year they turn 15', function () {
    $athlete = makeAthlete(attributes: ['birth_year' => 2011]);

    expect($athlete->age(2025))->toBe(14)
        ->and($athlete->ageClass(2025)->code)->toBe('u15')
        ->and($athlete->age(2026))->toBe(15)
        ->and($athlete->ageClass(2026)->code)->toBe('u15')
        ->and($athlete->ageClass(2027)->code)->toBe('u18');
});

it('maps the division string onto the relation in both directions', function () {
    $athlete = makeAthlete(attributes: ['division' => 'Compound']);
    expect($athlete->division_id)->toBe(Division::where('code', 'compound')->value('id'));

    $athlete->update(['division_id' => Division::where('code', 'barebow')->value('id')]);
    expect($athlete->fresh()->division)->toBe('barebow');
});

it('backfilled division_id from the existing division string', function () {
    // The relation column arrived in a migration, which maps the old strings by code.
    expect(Athlete::whereNotNull('division')->whereNull('division_id')->count())->toBe(0);
});

it('leaves division_id null for a string outside the master data', function () {
    expect(makeAthlete(attributes: ['division' => 'Longbow'])->division_id)->toBeNull();
});

it('exposes the target face code on round templates', function () {
    Sanctum::actingAs(makeAthlete()->user);

    $templates = collect($this->getJson('/api/round-templates')->assertOk()->json('data'))->keyBy('code');

    expect($templates['wa_720_70m']['target_face_code'])->toBe('wa122')
        ->and($templates['wa_indoor_18m_triple_recurve']['target_face_code'])->toBe('wa_triple40')
        ->and($templates['wa_720_70m']['face_cm'])->toBe(122);
});

it('returns a null target face code for a template without one', function () {
    $club = Club::create(['name' => 'Klub A']);
    $athlete = makeAthlete($club->id);
    RoundTemplate::create([
        'code' => 'tanpa_face', 'name' => 'Tanpa face', 'club_id' => $club->id,
        'scoring_profile_id' => RoundTemplate::first()->scoring_profile_id,
        'face_cm' => 40, 'distance_m' => 18, 'arrows_per_end' => 3, 'ends' => 10,
    ]);
    Sanctum::actingAs($athlete->user);

    expect(collect($this->getJson('/api/round-templates')->json('data'))->firstWhere('code', 'tanpa_face'))
        ->toHaveKey('target_face_code', null);
});
