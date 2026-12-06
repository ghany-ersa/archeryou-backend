<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** AR-019: a club logo for share cards, on the public disk. */
    public function up(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->string('logo_path')->nullable()->after('city');
        });
    }

    public function down(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->dropColumn('logo_path');
        });
    }
};
