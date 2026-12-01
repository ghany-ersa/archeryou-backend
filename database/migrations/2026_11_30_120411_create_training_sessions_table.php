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
        Schema::create('training_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('athlete_id')->constrained()->cascadeOnDelete();
            $table->foreignId('round_template_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['athlete_id', 'updated_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('training_sessions');
    }
};
