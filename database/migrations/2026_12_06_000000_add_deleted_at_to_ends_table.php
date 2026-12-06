<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting an end keeps its row (and arrows), so audit rows that point at it stay reachable from
 * the coach's audit view and the admin panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ends', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('ends', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
