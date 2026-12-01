<?php

use App\Models\Club;
use App\Models\RoundTemplate;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('seeds only the four horsebow rounds by default, and can be re-run', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(RoundTemplate::orderBy('distance_m')->pluck('distance_m')->all())->toBe([5, 10, 15, 20])
        ->and(RoundTemplate::where(['arrows_per_end' => 6, 'ends' => 6])->count())->toBe(4)
        ->and(RoundTemplate::with('scoringProfile')->get()->pluck('scoringProfile.code')->unique()->all())->toBe(['perdana_5'])
        ->and(User::count())->toBe(0)
        ->and(Club::count())->toBe(0);
});
