<?php

use App\Models\Athlete;
use App\Models\Club;
use App\Models\End;
use App\Models\RoundTemplate;
use App\Models\ScoringProfile;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\Scoring\EndScorer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function makeAthlete(?int $clubId = null, array $attributes = []): Athlete
{
    $user = User::factory()->create();

    return Athlete::create([
        'user_id' => $user->id, 'club_id' => $clubId, 'name' => $user->name,
        'gender' => 'F', 'birth_year' => 2009, 'division' => 'Horsebow', ...$attributes,
    ]);
}

function clubTemplate(Club $club, string $code): RoundTemplate
{
    $profile = ScoringProfile::create([
        'code' => "{$code}_face", 'name' => $code, 'club_id' => $club->id,
        'zones' => [['label' => '5', 'value' => 5, 'r' => 0.5], ['label' => '1', 'value' => 1, 'r' => 1], ['label' => 'M', 'value' => 0, 'is_miss' => true]],
    ]);

    return RoundTemplate::create([
        'code' => $code, 'name' => $code, 'scoring_profile_id' => $profile->id, 'club_id' => $club->id,
        'face_cm' => 60, 'distance_m' => 18, 'arrows_per_end' => 3, 'ends' => 10,
    ]);
}

function staff(string $role, Club $club): User
{
    return User::factory()->create(['role' => $role, 'club_id' => $club->id]);
}

/** The seeded catalog plus 10-ring rounds, which the scoring tests need for X and 6–10. */
function seedCatalog(): void
{
    test()->seed(DatabaseSeeder::class);

    foreach ([10, 20] as $distance) {
        RoundTemplate::create([
            'code' => "horsebow_{$distance}m_10ring", 'name' => "Horsebow {$distance}m (Skor 1–10)",
            'scoring_profile_id' => ScoringProfile::where('code', 'face1_10')->value('id'),
            'face_cm' => 40, 'distance_m' => $distance, 'arrows_per_end' => 6, 'ends' => 6,
        ]);
    }
}

/** A club with one account per staff role, its own round template, and an athlete with a score. */
function seedClubFixture(): void
{
    seedCatalog();
    $club = Club::create(['name' => 'Archeryou Club']);

    User::factory()->create(['role' => 'admin']);
    staff('club_admin', $club);
    staff('coach', $club);
    $athlete = makeAthlete($club->id);
    $athlete->user->update(['role' => 'athlete', 'club_id' => $club->id]);

    RoundTemplate::create([
        'code' => 'klub_demo_18m', 'name' => 'Latihan Klub 18 m', 'club_id' => $club->id,
        'scoring_profile_id' => ScoringProfile::where('code', 'face1_5')->value('id'),
        'face_cm' => 40, 'distance_m' => 18, 'arrows_per_end' => 6, 'ends' => 6,
    ]);

    makeEnd($athlete);
}

function makeEnd(Athlete $athlete, array $labels = ['9', '8']): End
{
    $template = RoundTemplate::with('scoringProfile')->where('code', 'horsebow_20m_10ring')->firstOrFail();
    $session = TrainingSession::create([
        'id' => (string) Str::uuid7(), 'athlete_id' => $athlete->id,
        'round_template_id' => $template->id, 'date' => '2026-11-30',
    ]);
    $end = $session->ends()->create(['id' => (string) Str::uuid7(), 'number' => 1, 'version' => 1]);
    $end->writeArrows(new EndScorer($template->scoringProfile->zones), array_map(fn ($l) => ['label' => $l], $labels));

    return $end;
}

/**
 * A stored session, scored the way sync scores it.
 *
 * @param  list<list<string>>  $ends  arrow labels per end
 */
function makeSession(Athlete $athlete, string $date, array $ends, string $template = 'horsebow_20m_10ring'): TrainingSession
{
    $roundTemplate = RoundTemplate::with('scoringProfile')->where('code', $template)->firstOrFail();
    $scorer = new EndScorer($roundTemplate->scoringProfile->zones);

    $session = TrainingSession::create([
        'athlete_id' => $athlete->id, 'round_template_id' => $roundTemplate->id, 'date' => $date,
    ]);

    foreach ($ends as $number => $labels) {
        $end = $session->ends()->create(['number' => $number + 1, 'version' => 1]);
        foreach ($labels as $idx => $label) {
            $zone = $scorer->zone($label);
            $end->arrows()->create([
                'idx' => $idx, 'label' => $zone['label'], 'value' => $zone['value'], 'is_x' => $zone['is_x'],
            ]);
        }
    }

    return $session;
}

function sessionPayload(string $sessionId, string $endId, int $version, array $labels = ['X', '9', 'M'], ?string $lockedAt = null, string $template = 'horsebow_20m_10ring', ?string $clubSessionId = null): array
{
    return ['sessions' => [[
        'id' => $sessionId, 'round_template_code' => $template, 'date' => '2026-11-30', 'note' => null,
        'club_session_id' => $clubSessionId,
        'ends' => [[
            'id' => $endId, 'number' => 1, 'version' => $version, 'locked_at' => $lockedAt,
            'arrows' => array_map(fn ($label, $i) => [
                'id' => (string) Str::uuid7(), 'idx' => $i, 'label' => $label, 'value' => 0, 'is_x' => false, 'x' => null, 'y' => null,
            ], $labels, array_keys($labels)),
        ]],
    ]]];
}
