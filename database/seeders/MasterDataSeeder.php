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
     * `master50` therefore comes before the open-ended `umum`.
     */
    public const DIVISIONS = [
        ['code' => 'recurve', 'name' => 'Recurve'],
        ['code' => 'compound', 'name' => 'Compound'],
        ['code' => 'barebow', 'name' => 'Barebow'],
        ['code' => 'nasional', 'name' => 'Nasional'],
        ['code' => 'horsebow', 'name' => 'Horsebow'],
    ];

    public const AGE_CLASSES = [
        ['code' => 'u10', 'name' => 'U10', 'min_age' => null, 'max_age' => 10],
        ['code' => 'u12', 'name' => 'U12', 'min_age' => null, 'max_age' => 12],
        ['code' => 'u15', 'name' => 'U15', 'min_age' => null, 'max_age' => 15],
        ['code' => 'u18', 'name' => 'U18', 'min_age' => null, 'max_age' => 18],
        ['code' => 'u21', 'name' => 'U21', 'min_age' => null, 'max_age' => 21],
        ['code' => 'master50', 'name' => 'Master 50+', 'min_age' => 50, 'max_age' => null],
        ['code' => 'umum', 'name' => 'Umum', 'min_age' => null, 'max_age' => null],
    ];

    public const TARGET_FACES = [
        ['code' => 'wa122', 'name' => 'WA 122 cm', 'size_cm' => 122, 'shape' => 'circle'],
        ['code' => 'wa80', 'name' => 'WA 80 cm', 'size_cm' => 80, 'shape' => 'circle'],
        ['code' => 'wa60', 'name' => 'WA 60 cm', 'size_cm' => 60, 'shape' => 'circle'],
        ['code' => 'wa40', 'name' => 'WA 40 cm', 'size_cm' => 40, 'shape' => 'circle'],
        ['code' => 'wa_triple40', 'name' => 'WA Triple 40 cm', 'size_cm' => 40, 'shape' => 'triple'],
        ['code' => 'perdana40', 'name' => 'PERDANA 40 cm', 'size_cm' => 40, 'shape' => 'other'],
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
