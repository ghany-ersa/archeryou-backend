<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('round_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->foreignId('scoring_profile_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('face_cm');
            $table->unsignedSmallInteger('distance_m');
            $table->unsignedTinyInteger('arrows_per_end');
            $table->unsignedSmallInteger('ends');
            $table->unsignedSmallInteger('end_time_limit_s')->nullable();
            $table->boolean('verified')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('round_templates');
    }
};
