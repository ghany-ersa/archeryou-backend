<?php

namespace Database\Seeders;

use App\Models\RoundTemplate;
use App\Models\ScoringProfile;
use App\Models\TargetFace;
use Illuminate\Database\Seeder;

/** The horsebow rounds at 5–20 m, with the one scoring profile and target face they need. */
class HorsebowSeeder extends Seeder
{
    public const TEMPLATES = ['horsebow_5m', 'horsebow_10m', 'horsebow_15m', 'horsebow_20m'];

    public function run(): void
    {
        $face = collect(MasterDataSeeder::TARGET_FACES)->firstWhere('code', 'perdana40');
        $face = TargetFace::updateOrCreate(['code' => $face['code']], $face);

        $p = collect($this->json('scoring-profiles.json'))->firstWhere('code', 'perdana_5');
        $profile = ScoringProfile::updateOrCreate(['code' => $p['code']], [
            'name' => $p['name'],
            'zones' => $p['zones'],
            'verified' => $p['verified'] ?? false,
            'drawable' => $p['drawable'] ?? true,
        ]);

        foreach (collect($this->json('round-templates.json'))->whereIn('code', self::TEMPLATES) as $t) {
            RoundTemplate::updateOrCreate(['code' => $t['code']], [
                'name' => $t['name'],
                'scoring_profile_id' => $profile->id,
                'face_cm' => $t['face_cm'],
                'target_face_id' => $face->id,
                'distance_m' => $t['distance_m'],
                'arrows_per_end' => $t['arrows_per_end'],
                'ends' => $t['ends'],
                'end_time_limit_s' => $t['end_time_limit_s'],
                'verified' => $t['verified'],
            ]);
        }
    }

    private function json(string $file): array
    {
        return json_decode(file_get_contents(base_path('../shared/'.$file)), true, flags: JSON_THROW_ON_ERROR);
    }
}
