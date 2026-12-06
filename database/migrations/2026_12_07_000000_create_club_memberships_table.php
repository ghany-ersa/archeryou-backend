<?php

use App\Models\Club;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who belonged to which club and when (AR-023), plus join requests (AR-026). A club only sees
     * training created while the athlete was a member.
     */
    public function up(): void
    {
        Schema::create('club_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('athlete_id')->constrained()->cascadeOnDelete();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->enum('status', ['pending', 'active', 'rejected', 'cancelled', 'left', 'removed', 'claimed']);
            $table->timestamp('requested_at');
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->index(['athlete_id', 'status']);
            $table->index(['club_id', 'status']);
        });

        // Current members keep seeing exactly what they see today: their whole history, and every
        // pertemuan of their club (some were entered before the athlete's profile existed).
        $now = now();
        DB::table('athletes')->whereNotNull('club_id')->orderBy('id')->each(function ($a) use ($now) {
            $firstPertemuan = DB::table('club_sessions')->where('club_id', $a->club_id)->min('date');
            $since = collect([$a->created_at ?? $now, $firstPertemuan])->filter()->min();
            DB::table('club_memberships')->insert([
                'athlete_id' => $a->id, 'club_id' => $a->club_id, 'status' => 'active',
                'requested_at' => $since, 'joined_at' => $since,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        });

        Schema::table('clubs', function (Blueprint $table) {
            $table->string('join_code', 6)->nullable()->unique()->after('city');
            $table->boolean('join_open')->default(true)->after('join_code');
        });

        DB::table('clubs')->orderBy('id')->each(function ($club) {
            DB::table('clubs')->where('id', $club->id)->update(['join_code' => Club::newJoinCode()]);
        });
    }

    public function down(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->dropUnique(['join_code']);
            $table->dropColumn(['join_code', 'join_open']);
        });
        Schema::dropIfExists('club_memberships');
    }
};
