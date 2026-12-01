<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** What a real installation starts with: the horsebow catalog only, no accounts or sample data. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(HorsebowSeeder::class);
    }
}
