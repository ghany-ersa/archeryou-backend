<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoundTemplate;
use App\Models\ScoringProfile;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function scoringProfiles(Request $request)
    {
        return ['data' => ScoringProfile::visibleTo($request->user()->catalogClubId())->orderBy('id')->get()
            ->map->only('code', 'name', 'verified', 'drawable', 'zones')];
    }

    public function roundTemplates(Request $request)
    {
        return ['data' => RoundTemplate::visibleTo($request->user()->catalogClubId())
            ->with(['scoringProfile:id,code', 'targetFace:id,code'])->orderBy('id')->get()
            ->map(fn (RoundTemplate $t) => [
                'code' => $t->code,
                'name' => $t->name,
                'scoring_profile_code' => $t->scoringProfile->code,
                'face_cm' => $t->face_cm,
                'target_face_code' => $t->targetFace?->code,
                'distance_m' => $t->distance_m,
                'arrows_per_end' => $t->arrows_per_end,
                'ends' => $t->ends,
                'end_time_limit_s' => $t->end_time_limit_s,
                'verified' => $t->verified,
            ])];
    }
}
