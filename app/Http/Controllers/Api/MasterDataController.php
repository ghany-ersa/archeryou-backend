<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgeClass;
use App\Models\Division;
use App\Models\TargetFace;

class MasterDataController extends Controller
{
    public function __invoke()
    {
        return ['data' => [
            'divisions' => Division::orderBy('sort_order')->get()->map->only('code', 'name'),
            'age_classes' => AgeClass::orderBy('sort_order')->get()->map->only('code', 'name', 'min_age', 'max_age'),
            // AR-043: `scoring_profile_code` null = the face cannot be picked for a training plan.
            'target_faces' => TargetFace::with('scoringProfile:id,code,drawable')->orderBy('size_cm')->orderBy('code')->get()
                ->map(fn (TargetFace $f) => [
                    ...$f->only('code', 'name', 'size_cm', 'shape'),
                    'scoring_profile_code' => $f->scoringProfile?->code,
                    'drawable' => (bool) $f->scoringProfile?->drawable,
                ]),
        ]];
    }
}
