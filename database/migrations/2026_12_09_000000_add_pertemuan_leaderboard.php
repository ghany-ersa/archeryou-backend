<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Leaderboard per pertemuan (AR-068): off unless the coach turns it on, a name athletes may
     * hide (null = by age), and scores a coach keeps out of the ranking.
     */
    public function up(): void
    {
        Schema::table('club_sessions', function (Blueprint $table) {
            $table->boolean('leaderboard_enabled')->default(false)->after('note');
        });
        Schema::table('athletes', function (Blueprint $table) {
            $table->boolean('leaderboard_hidden')->nullable();
        });
        Schema::table('training_sessions', function (Blueprint $table) {
            $table->boolean('leaderboard_hidden')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('training_sessions', fn (Blueprint $table) => $table->dropColumn('leaderboard_hidden'));
        Schema::table('athletes', fn (Blueprint $table) => $table->dropColumn('leaderboard_hidden'));
        Schema::table('club_sessions', fn (Blueprint $table) => $table->dropColumn('leaderboard_enabled'));
    }
};
