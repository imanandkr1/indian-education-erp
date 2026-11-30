<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Parental Consents Foundation Table (DPDP 2023/2027 Readiness, Tenant DB).
 *
 * guardian_id and student_id are indexed BIGINT UNSIGNED columns in Stage 5;
 * foreign key constraints to guardians/students will be attached in Stage 7
 * once Student module tables are migrated.
 *
 * AGENTS.md Rule 6: Never wrap DDL inside DB::transaction().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parental_consents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('guardian_id');
            $table->unsignedBigInteger('student_id');
            $table->string('consent_category', 60);
            $table->enum('channel', ['push', 'whatsapp', 'dlt_sms', 'portal_processing']);
            $table->boolean('is_granted')->default(false);
            $table->string('purpose_text', 255);
            $table->string('policy_version', 20);
            $table->string('verification_method', 40);
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(
                ['guardian_id', 'student_id', 'consent_category', 'channel'],
                'pc_guardian_student_cat_chan_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parental_consents');
    }
};
