<?php

namespace Database\Seeders;

use App\Models\RoundTemplate;
use App\Models\ScoringProfile;
use App\Models\TargetFace;
use Illuminate\Database\Seeder;

/** The horsebow catalog: master data, the 1–5 and 1–10 scoring on a 40 cm face, and one 1–5 round per distance. */
class HorsebowSeeder extends Seeder
{
    /** U9: 5 m, U12: 10 m, U18: 20 m, Umum: 30 m and 50 m. */
    public const DISTANCES = [5, 10, 20, 30, 50];

    /**
     * Keyed by scoring profile code. The zones are written out here, not read from `shared/`,
     * because a deployed server only has the backend folder. `r` is the zone's outer radius.
     */
    private const SCORINGS = [
        'face1_5' => [
            'label' => '1–5', 'verified' => false,
            'zones' => [
                ['label' => '5', 'value' => 5, 'color' => '#FFFFFF', 'r' => 0.2],
                ['label' => '4', 'value' => 4, 'color' => '#FFE552', 'r' => 0.4],
                ['label' => '3', 'value' => 3, 'color' => '#F65058', 'r' => 0.6],
                ['label' => '2', 'value' => 2, 'color' => '#00B4E4', 'r' => 0.8],
                ['label' => '1', 'value' => 1, 'color' => '#1A1A1A', 'r' => 1.0],
                ['label' => 'M', 'value' => 0, 'is_miss' => true, 'color' => '#9E9E9E'],
            ],
        ],
        'face1_10' => [
            'label' => '1–10', 'verified' => true,
            'zones' => [
                ['label' => 'X', 'value' => 10, 'is_x' => true, 'color' => '#FFE552', 'r' => 0.05],
                ['label' => '10', 'value' => 10, 'color' => '#FFE552', 'r' => 0.1],
                ['label' => '9', 'value' => 9, 'color' => '#FFE552', 'r' => 0.2],
                ['label' => '8', 'value' => 8, 'color' => '#F65058', 'r' => 0.3],
                ['label' => '7', 'value' => 7, 'color' => '#F65058', 'r' => 0.4],
                ['label' => '6', 'value' => 6, 'color' => '#00B4E4', 'r' => 0.5],
                ['label' => '5', 'value' => 5, 'color' => '#00B4E4', 'r' => 0.6],
                ['label' => '4', 'value' => 4, 'color' => '#1A1A1A', 'r' => 0.7],
                ['label' => '3', 'value' => 3, 'color' => '#1A1A1A', 'r' => 0.8],
                ['label' => '2', 'value' => 2, 'color' => '#FFFFFF', 'r' => 0.9],
                ['label' => '1', 'value' => 1, 'color' => '#FFFFFF', 'r' => 1.0],
                ['label' => 'M', 'value' => 0, 'is_miss' => true, 'color' => '#9E9E9E'],
            ],
        ],
    ];

    public function run(): void
    {
        $this->call(MasterDataSeeder::class);

        foreach (self::SCORINGS as $code => $scoring) {
            ScoringProfile::updateOrCreate(['code' => $code], [
                'name' => "40 cm (Skor {$scoring['label']})",
                'zones' => $scoring['zones'],
                'verified' => $scoring['verified'],
                'drawable' => true,
            ]);
        }

        // AR-043: each face is scored by the profile with the same code.
        foreach (array_keys(self::SCORINGS) as $code) {
            TargetFace::where('code', $code)->update(['scoring_profile_id' => ScoringProfile::where('code', $code)->value('id')]);
        }

        $this->roundTemplates();
    }

    private function roundTemplates(): void
    {
        $profileId = ScoringProfile::where('code', 'face1_5')->value('id');
        $faceId = TargetFace::where('code', 'face1_5')->value('id');

        foreach (self::DISTANCES as $distance) {
            RoundTemplate::updateOrCreate(['code' => "horsebow_{$distance}m"], [
                'name' => "Horsebow {$distance}m",
                'scoring_profile_id' => $profileId,
                'face_cm' => 40,
                'target_face_id' => $faceId,
                'distance_m' => $distance,
                'arrows_per_end' => 6,
                'ends' => 6,
                'end_time_limit_s' => null,
                'verified' => false,
            ]);
        }
    }
}
