<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** AR-017 adds the `coach` source; a string keeps the next source from needing an enum change. */
    public function up(): void
    {
        Schema::table('score_audit_logs', function (Blueprint $table) {
            $table->string('source', 20)->change();
        });
    }

    public function down(): void
    {
        Schema::table('score_audit_logs', function (Blueprint $table) {
            $table->enum('source', ['sync', 'admin', 'api'])->change();
        });
    }
};
