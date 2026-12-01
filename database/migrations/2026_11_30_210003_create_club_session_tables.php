<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('round_template_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            $table->string('title')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['club_id', 'date']);
        });

        Schema::create('club_session_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('club_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('athlete_id')->constrained()->cascadeOnDelete();
            $table->enum('status', ['present', 'absent', 'excused', 'late']);
            $table->text('coach_note')->nullable();
            $table->timestamps();
            $table->unique(['club_session_id', 'athlete_id']);
        });

        Schema::table('training_sessions', function (Blueprint $table) {
            $table->foreignUuid('club_session_id')->nullable()->after('athlete_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('training_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('club_session_id');
        });

        Schema::dropIfExists('club_session_attendances');
        Schema::dropIfExists('club_sessions');
    }
};
