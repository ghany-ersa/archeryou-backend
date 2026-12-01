<?php

use App\Models\AgeClass;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Division;
use App\Models\RoundTemplate;
use App\Models\TargetFace;
use Database\Seeders\HorsebowSeeder;
use Database\Seeders\MasterDataSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(HorsebowSeeder::class);
});

it('serves divisions, age classes and target faces', function () {
    Sanctum::actingAs(makeAthlete()->user);

    $this->getJson('/api/master-data')->assertOk()
        ->assertJsonStructure(['data' => [
            'divisions' => [['code', 'name']],
            'age_classes' => [['code', 'name', 'min_age', 'max_age']],
            'target_faces' => [['code', 'name', 'size_cm', 'shape']],
        ]])
        ->assertJsonPath('data.divisions.0.code', 'horsebow')
        ->assertJsonPath('data.age_classes.0', ['code' => 'u9', 'name' => 'U9', 'min_age' => 5, 'max_age' => 9]);

    expect($this->getJson('/api/master-data')->json('data.target_faces.*.code'))
        ->toEqualCanonicalizing(['face1_5', 'face1_10']);
});

it('requires authentication for master data', function () {
    $this->getJson('/api/master-data')->assertUnauthorized();
});

it('is idempotent when the master data seeder runs again', function () {
    $this->seed(MasterDataSeeder::class);
    $this->seed(MasterDataSeeder::class);

    expect([Division::count(), AgeClass::count(), TargetFace::count()])->toBe([1, 4, 2]);
});

it('puts an athlete in the narrowest age class, bounds inclusive', function (int $age, ?string $code) {
    expect(AgeClass::forAge($age)?->code)->toBe($code);
})->with([
    'below every bound falls back to the open class' => [4, 'umum'],
    'on the U9 lower bound' => [5, 'u9'],
    'on the U9 upper bound' => [9, 'u9'],
    'on the U12 lower bound' => [10, 'u12'],
    'on the U12 upper bound' => [12, 'u12'],
    'on the U18 lower bound' => [13, 'u18'],
    'on the U18 upper bound' => [18, 'u18'],
    'past every upper bound falls back to the open class' => [19, 'umum'],
]);

it('computes age by calendar year, so a U12 athlete moves up the year they turn 13', function () {
    $athlete = makeAthlete(attributes: ['birth_year' => 2014]);

    expect($athlete->age(2025))->toBe(11)
        ->and($athlete->ageClass(2025)->code)->toBe('u12')
        ->and($athlete->ageClass(2026)->code)->toBe('u12')
        ->and($athlete->ageClass(2027)->code)->toBe('u18');
});

it('maps the division string onto the relation in both directions', function () {
    $athlete = makeAthlete(attributes: ['division' => 'Horsebow']);
    expect($athlete->division_id)->toBe(Division::where('code', 'horsebow')->value('id'));

    $athlete->update(['division_id' => Division::create(['code' => 'longbow', 'name' => 'Longbow'])->id]);
    expect($athlete->fresh()->division)->toBe('longbow');
});

it('backfilled division_id from the existing division string', function () {
    // The relation column arrived in a migration, which maps the old strings by code.
    expect(Athlete::whereNotNull('division')->whereNull('division_id')->count())->toBe(0);
});

it('leaves division_id null for a string outside the master data', function () {
    expect(makeAthlete(attributes: ['division' => 'Crossbow'])->division_id)->toBeNull();
});

it('exposes the target face code on round templates', function () {
    Sanctum::actingAs(makeAthlete()->user);

    $templates = collect($this->getJson('/api/round-templates')->assertOk()->json('data'))->keyBy('code');

    expect($templates['horsebow_5m']['target_face_code'])->toBe('face1_5')
        ->and($templates['horsebow_50m']['face_cm'])->toBe(40);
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
