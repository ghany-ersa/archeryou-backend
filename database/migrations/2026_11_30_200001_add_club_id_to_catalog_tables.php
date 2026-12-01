<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['scoring_profiles', 'round_templates'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('club_id')->nullable()->constrained()->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['scoring_profiles', 'round_templates'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('club_id');
            });
        }
    }
};
