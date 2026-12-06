<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * AR-043: a target face decides how it is scored. AR-042: athletes own training plans
     * (personal round templates), archived instead of deleted so old sessions keep reading.
     */
    public function up(): void
    {
        Schema::table('target_faces', function (Blueprint $table) {
            $table->foreignId('scoring_profile_id')->nullable()->after('shape')->constrained()->nullOnDelete();
        });

        // The seeded faces share their code with the profile that scores them.
        foreach (DB::table('target_faces')->get(['id', 'code']) as $face) {
            $profileId = DB::table('scoring_profiles')->where('code', $face->code)->whereNull('club_id')->value('id');
            if ($profileId) {
                DB::table('target_faces')->where('id', $face->id)->update(['scoring_profile_id' => $profileId]);
            }
        }

        Schema::table('round_templates', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('club_id')->constrained()->cascadeOnDelete();
            $table->timestamp('archived_at')->nullable()->after('verified');
        });
    }

    public function down(): void
    {
        Schema::table('round_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn('archived_at');
        });
        Schema::table('target_faces', function (Blueprint $table) {
            $table->dropConstrainedForeignId('scoring_profile_id');
        });
    }
};
