<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Append-Only SHA-256 Hash-Chained Audit Logs Table (Tenant DB).
 *
 * Intentionally omits updated_at and deleted_at — immutable audit chain.
 * AGENTS.md Rules 5, 6: Never wrap DDL inside DB::transaction().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_role', 64)->nullable();
            $table->unsignedBigInteger('break_glass_actor_id')->nullable();
            $table->string('event_type', 80);
            $table->string('auditable_type', 120)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('payload_json');
            $table->char('previous_hash', 64);
            $table->char('row_hash', 64)->unique();
            $table->timestamp('occurred_at');

            $table->index(['auditable_type', 'auditable_id'], 'al_auditable_idx');
            $table->index('occurred_at', 'al_occurred_idx');
            $table->index('break_glass_actor_id', 'al_break_glass_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
