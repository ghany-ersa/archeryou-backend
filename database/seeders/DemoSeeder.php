<?php

namespace Database\Seeders;

use App\Models\Athlete;
use App\Models\Club;
use App\Models\ClubSession;
use App\Models\ClubSessionAttendance;
use App\Models\Division;
use App\Models\RoundTemplate;
use App\Models\ScoringProfile;
use App\Models\TargetFace;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\Scoring\EndScorer;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Demo club, accounts and scores: `php artisan db:seed --class=DemoSeeder`. Also the test fixture. */
class DemoSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([MasterDataSeeder::class, ScoringDataSeeder::class]);

        $club = Club::firstOrCreate(['name' => 'Klub Panahan Demo'], ['city' => 'Yogyakarta']);

        $this->user('admin@example.com', 'Admin Demo', 'admin');
        $this->user('club@example.com', 'Admin Klub Demo', 'club_admin', $club);
        $this->user('coach@example.com', 'Pelatih Demo', 'coach', $club);
        $athleteUser = $this->user('atlet@example.com', 'Atlet Demo', 'athlete', $club);

        $profile = ScoringProfile::updateOrCreate(['code' => 'klub_demo_5ring'], [
            'name' => 'Face 1–5 Klub Demo',
            'zones' => collect([5 => '#FFE552', 4 => '#F65058', 3 => '#00B4E4', 2 => '#1A1A1A', 1 => '#FFFFFF'])
                ->map(fn ($color, $v) => ['label' => (string) $v, 'value' => $v, 'color' => $color, 'r' => round((6 - $v) / 5, 2)])
                ->values()->push(['label' => 'M', 'value' => 0, 'is_miss' => true, 'color' => '#9E9E9E'])->all(),
            'verified' => false,
            'drawable' => true,
            'club_id' => $club->id,
        ]);

        RoundTemplate::updateOrCreate(['code' => 'klub_demo_18m'], [
            'name' => 'Latihan Klub 18 m (Face 1–5)',
            'scoring_profile_id' => $profile->id,
            'face_cm' => 60,
            'target_face_id' => TargetFace::where('code', 'wa60')->value('id'),
            'distance_m' => 18,
            'arrows_per_end' => 6,
            'ends' => 6,
            'verified' => false,
            'club_id' => $club->id,
        ]);

        $recurve = Division::where('code', 'recurve')->firstOrFail();
        $athletes = [
            Athlete::updateOrCreate(['user_id' => $athleteUser->id], [
                'club_id' => $club->id, 'name' => 'Atlet Demo', 'gender' => 'M', 'birth_year' => 2008,
                'division' => $recurve->code, 'division_id' => $recurve->id,
            ]),
            Athlete::updateOrCreate(['name' => 'Sari Demo', 'club_id' => $club->id], [
                'gender' => 'F', 'birth_year' => 2010, 'division' => $recurve->code, 'division_id' => $recurve->id,
            ]),
        ];

        mt_srand(2026);
        $template = RoundTemplate::with('scoringProfile')->where('code', 'wa_indoor_18m')->firstOrFail();
        foreach ($athletes as $i => $athlete) {
            $this->trainingSessions($athlete, $template, 6.8 + $i * 0.6);
        }

        $this->clubSession($club, $template, $athletes);
    }

    /** One pertemuan with attendance, linked to the newest score of each athlete. */
    private function clubSession(Club $club, RoundTemplate $template, array $athletes): void
    {
        $session = ClubSession::firstOrCreate(
            ['club_id' => $club->id, 'date' => today()->subDays(7)->toDateString()],
            [
                'id' => (string) Str::uuid7(),
                'round_template_id' => $template->id,
                'title' => 'Latihan Rutin Minggu Ini',
                'note' => 'Fokus pada konsistensi rambahan.',
                'created_by' => User::where('email', 'coach@example.com')->value('id'),
            ],
        );

        foreach ($athletes as $i => $athlete) {
            ClubSessionAttendance::updateOrCreate(
                ['club_session_id' => $session->id, 'athlete_id' => $athlete->id],
                ['status' => $i === 0 ? 'present' : 'late', 'coach_note' => $i === 0 ? 'Bidikan stabil.' : 'Datang terlambat 10 menit.'],
            );

            $athlete->trainingSessions()->latest('date')->first()?->update(['club_session_id' => $session->id]);
        }
    }

    private function user(string $email, string $name, string $role, ?Club $club = null): User
    {
        return User::updateOrCreate(['email' => $email], [
            'name' => $name, 'password' => 'password', 'role' => $role, 'club_id' => $club?->id,
        ]);
    }

    private function trainingSessions(Athlete $athlete, RoundTemplate $template, float $skill): void
    {
        if ($athlete->trainingSessions()->exists()) {
            return;
        }

        $scorer = new EndScorer($template->scoringProfile->zones);

        for ($n = 0; $n < 8; $n++) {
            $session = TrainingSession::create([
                'id' => (string) Str::uuid7(),
                'athlete_id' => $athlete->id,
                'round_template_id' => $template->id,
                'date' => today()->subDays(7 * (8 - $n) - mt_rand(0, 3))->toDateString(),
                'note' => null,
            ]);

            for ($e = 1; $e <= $template->ends; $e++) {
                $end = $session->ends()->create(['id' => (string) Str::uuid7(), 'number' => $e, 'version' => 1]);

                for ($k = 0; $k < $template->arrows_per_end; $k++) {
                    $value = (int) round($skill + $n * 0.15 + (mt_rand(0, 100) + mt_rand(0, 100) - 100) / 30);
                    $label = match (true) {
                        $value >= 10 => mt_rand(0, 2) === 0 ? 'X' : '10',
                        $value <= 0 => 'M',
                        default => (string) $value,
                    };
                    $zone = $scorer->zone($label);

                    $end->arrows()->create([
                        'id' => (string) Str::uuid7(), 'idx' => $k, 'label' => $zone['label'], 'value' => $zone['value'], 'is_x' => $zone['is_x'],
                    ]);
                }
            }
        }
    }
}
