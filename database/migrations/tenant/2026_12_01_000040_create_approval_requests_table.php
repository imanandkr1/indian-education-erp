<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Create Approval Requests Table (Maker-Checker Engine, Tenant DB).
 *
 * Enforces `checker_user_id <> maker_user_id` at BOTH service AND SQL CHECK levels.
 * AGENTS.md Rule 6: Never wrap DDL inside DB::transaction().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $table->string('approvable_type', 120);
            $table->unsignedBigInteger('approvable_id');
            $table->string('action_type', 80);
            $table->foreignId('maker_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('checker_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled', 'expired'])->default('pending');
            $table->json('payload_json');
            $table->text('maker_reason');
            $table->text('checker_reason')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'action_type'], 'ar_status_action_idx');
            $table->index(['approvable_type', 'approvable_id'], 'ar_approvable_idx');
        });

        DB::statement(
            'ALTER TABLE `approval_requests` ADD CONSTRAINT `chk_approval_checker_distinct` CHECK (`checker_user_id` IS NULL OR `checker_user_id` <> `maker_user_id`)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};
