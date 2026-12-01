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
            'target_faces' => TargetFace::orderBy('size_cm')->orderBy('code')->get()->map->only('code', 'name', 'size_cm', 'shape'),
        ]];
    }
}
