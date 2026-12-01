<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('score_audit_logs', function (Blueprint $table) {
            $table->id();
            // No foreign key: log rows outlive the ends they describe.
            $table->uuid('end_id')->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('action', ['created', 'updated', 'conflict_resolved', 'admin_edit', 'deleted']);
            $table->enum('source', ['sync', 'admin', 'api']);
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('score_audit_logs');
    }
};
