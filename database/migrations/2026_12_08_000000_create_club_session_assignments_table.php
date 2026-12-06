<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * AR-067: athletes of one pertemuan shoot different distances. The pertemuan's template is the
     * default; a row here gives one athlete another. Kept apart from invitations so setting a
     * distance never turns an open pertemuan into an invite-only one.
     */
    public function up(): void
    {
        Schema::create('club_session_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('club_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('athlete_id')->constrained()->cascadeOnDelete();
            $table->foreignId('round_template_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['club_session_id', 'athlete_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_session_assignments');
    }
};
