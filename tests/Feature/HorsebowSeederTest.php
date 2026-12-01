<?php

use App\Models\AgeClass;
use App\Models\Club;
use App\Models\Division;
use App\Models\RoundTemplate;
use App\Models\ScoringProfile;
use App\Models\TargetFace;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('seeds only the horsebow catalog by default, and can be re-run', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(RoundTemplate::orderBy('distance_m')->pluck('distance_m')->all())->toBe([5, 10, 20, 30, 50])
        ->and(RoundTemplate::where(['arrows_per_end' => 6, 'ends' => 6])->count())->toBe(5)
        ->and(RoundTemplate::with('scoringProfile')->get()->pluck('scoringProfile.code')->unique()->values()->all())->toBe(['face1_5'])
        ->and(ScoringProfile::count())->toBe(2)
        ->and(TargetFace::pluck('size_cm', 'code')->all())->toEqual(['face1_5' => 40, 'face1_10' => 40])
        ->and(Division::pluck('code')->all())->toBe(['horsebow'])
        ->and(AgeClass::orderBy('sort_order')->pluck('code')->all())->toBe(['u9', 'u12', 'u18', 'umum'])
        ->and(User::count())->toBe(0)
        ->and(Club::count())->toBe(0);
});

// shared/ stays the reference for the apps; the seeder keeps its own copy for the server.
it('seeds the same zones as shared/scoring-profiles.json', function () {
    $this->seed(DatabaseSeeder::class);
    $shared = collect(json_decode(file_get_contents(base_path('../shared/scoring-profiles.json')), true))->keyBy('code');

    foreach (ScoringProfile::all() as $profile) {
        expect($profile->zones)->toEqual($shared[$profile->code]['zones'])
            ->and($profile->verified)->toBe($shared[$profile->code]['verified']);
    }
});
