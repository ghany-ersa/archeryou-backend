<?php

namespace Database\Seeders;

use App\Models\RoundTemplate;
use App\Models\ScoringProfile;
use App\Models\TargetFace;
use Illuminate\Database\Seeder;

class ScoringDataSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->json('scoring-profiles.json') as $p) {
            ScoringProfile::updateOrCreate(['code' => $p['code']], [
                'name' => $p['name'],
                'zones' => $p['zones'],
                'verified' => $p['verified'] ?? false,
                'drawable' => $p['drawable'] ?? true,
            ]);
        }

        $profiles = ScoringProfile::pluck('id', 'code');
        $faces = TargetFace::pluck('id', 'code');

        foreach ($this->json('round-templates.json') as $t) {
            RoundTemplate::updateOrCreate(['code' => $t['code']], [
                'name' => $t['name'],
                'scoring_profile_id' => $profiles[$t['scoring_profile_code']],
                'face_cm' => $t['face_cm'],
                'target_face_id' => $faces->get($t['target_face_code'] ?? ''),
                'distance_m' => $t['distance_m'],
                'arrows_per_end' => $t['arrows_per_end'],
                'ends' => $t['ends'],
                'end_time_limit_s' => $t['end_time_limit_s'] ?? null,
                'verified' => $t['verified'] ?? false,
            ]);
        }
    }

    private function json(string $file): array
    {
        return json_decode(file_get_contents(base_path('../shared/'.$file)), true, flags: JSON_THROW_ON_ERROR);
    }
}
