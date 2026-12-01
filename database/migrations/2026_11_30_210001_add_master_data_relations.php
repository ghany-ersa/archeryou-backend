<?php

use Database\Seeders\MasterDataSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->foreignId('division_id')->nullable()->after('division')->constrained()->nullOnDelete();
        });

        Schema::table('round_templates', function (Blueprint $table) {
            $table->foreignId('target_face_id')->nullable()->after('face_cm')->constrained()->nullOnDelete();
        });

        // The master data has to exist before we can map the old strings onto it, and seeders
        // only run after every migration. The seeder is idempotent, so seeding it again later
        // is harmless.
        (new MasterDataSeeder)->run();

        $divisions = DB::table('divisions')->pluck('id', 'code');
        foreach ($divisions as $code => $id) {
            DB::table('athletes')->whereRaw('lower(division) = ?', [$code])->update(['division_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('division_id');
        });

        Schema::table('round_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('target_face_id');
        });
    }
};
