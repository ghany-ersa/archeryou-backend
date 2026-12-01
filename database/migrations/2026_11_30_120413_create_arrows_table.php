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
        Schema::create('arrows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('end_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('idx');
            $table->string('label', 8);
            $table->unsignedSmallInteger('value');
            $table->boolean('is_x')->default(false);
            $table->float('x')->nullable();
            $table->float('y')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('arrows');
    }
};
