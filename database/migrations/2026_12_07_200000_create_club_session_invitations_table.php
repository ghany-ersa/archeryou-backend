<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** AR-005: a pertemuan for some athletes only. No rows = the whole club, as before. */
    public function up(): void
    {
        Schema::create('club_session_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('club_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('athlete_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['club_session_id', 'athlete_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_session_invitations');
    }
};
