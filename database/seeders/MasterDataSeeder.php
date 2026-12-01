<?php

namespace Database\Seeders;

use App\Models\AgeClass;
use App\Models\Division;
use App\Models\TargetFace;
use Illuminate\Database\Seeder;

class MasterDataSeeder extends Seeder
{
    /**
     * Global master data: divisions, age classes and target faces. Keyed by `code` and
     * written with `updateOrCreate`, so re-running only refreshes the labels.
     *
     * `sort_order` doubles as the age-class specificity order — see `AgeClass::forAge()`.
     * The open-ended `umum` therefore comes last.
     */
    public const DIVISIONS = [
        ['code' => 'horsebow', 'name' => 'Horsebow'],
    ];

    public const AGE_CLASSES = [
        ['code' => 'u9', 'name' => 'U9', 'min_age' => 5, 'max_age' => 9],
        ['code' => 'u12', 'name' => 'U12', 'min_age' => 10, 'max_age' => 12],
        ['code' => 'u18', 'name' => 'U18', 'min_age' => 13, 'max_age' => 18],
        ['code' => 'umum', 'name' => 'Umum', 'min_age' => null, 'max_age' => null],
    ];

    /** One 40 cm face per scoring system. */
    public const TARGET_FACES = [
        ['code' => 'face1_5', 'name' => '40 cm (Skor 1–5)', 'size_cm' => 40, 'shape' => 'other'],
        ['code' => 'face1_10', 'name' => '40 cm (Skor 1–10)', 'size_cm' => 40, 'shape' => 'circle'],
    ];

    public function run(): void
    {
        foreach (self::DIVISIONS as $i => $row) {
            Division::updateOrCreate(['code' => $row['code']], [...$row, 'sort_order' => ($i + 1) * 10]);
        }

        foreach (self::AGE_CLASSES as $i => $row) {
            AgeClass::updateOrCreate(['code' => $row['code']], [...$row, 'sort_order' => ($i + 1) * 10]);
        }

        foreach (self::TARGET_FACES as $row) {
            TargetFace::updateOrCreate(['code' => $row['code']], $row);
        }
    }
}
