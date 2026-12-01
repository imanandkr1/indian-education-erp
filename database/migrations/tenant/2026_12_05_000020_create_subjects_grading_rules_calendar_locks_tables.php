<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Create Stage 6 Academic Curriculum, Grading, Promotion, Calendar & Period Lock Tables (Tenant DB):
 * subjects, subject_groups, subject_group_items, grading_scales, grading_scale_bands,
 * promotion_rules, academic_calendar_events, academic_period_locks.
 *
 * AGENTS.md Rules 1, 3, 6:
 *  - Zero float/double; DECIMAL(5,2) used strictly for credit_hours, percentages, and grade_point.
 *  - Never wrap DDL inside DB::transaction().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('board_id')->nullable()->constrained('boards')->nullOnDelete();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->enum('subject_type', ['core', 'elective', 'language', 'co_scholastic', 'lab'])->default('core');
            $table->boolean('has_theory')->default(true);
            $table->boolean('has_practical')->default(false);
            $table->decimal('credit_hours', 5, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subject_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_unit_id')->constrained('academic_units')->cascadeOnDelete();
            $table->foreignId('board_id')->nullable()->constrained('boards')->nullOnDelete();
            $table->string('name', 120);
            $table->string('stream_code', 32)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['academic_unit_id', 'name'], 'sg_unit_name_unique');
            $table->index(['academic_unit_id', 'stream_code'], 'sg_unit_stream_idx');
        });

        Schema::create('subject_group_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subject_group_id')->constrained('subject_groups')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->boolean('is_mandatory')->default(true);
            $table->unsignedSmallInteger('display_order')->default(1);
            $table->timestamps();

            $table->unique(['subject_group_id', 'subject_id'], 'sgi_group_subject_unique');
        });

        Schema::create('grading_scales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('board_id')->nullable()->constrained('boards')->nullOnDelete();
            $table->string('name', 120);
            $table->enum('scale_type', ['percentage_grade', 'marks_band', 'gpa_10'])->default('percentage_grade');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['board_id', 'name'], 'gs_board_name_unique');
            $table->index(['board_id', 'is_default'], 'gs_board_default_idx');
        });

        Schema::create('grading_scale_bands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('grading_scale_id')->constrained('grading_scales')->cascadeOnDelete();
            $table->decimal('min_percentage', 5, 2);
            $table->decimal('max_percentage', 5, 2);
            $table->string('grade_label', 16);
            $table->decimal('grade_point', 5, 2)->nullable();
            $table->boolean('is_passing')->default(true);
            $table->string('remark', 80)->nullable();
            $table->timestamps();

            $table->index(['grading_scale_id', 'min_percentage', 'max_percentage'], 'gsb_scale_pct_idx');
        });

        DB::statement(
            'ALTER TABLE `grading_scale_bands` ADD CONSTRAINT `chk_gsb_pct_range` CHECK (`min_percentage` >= 0.00 AND `max_percentage` <= 100.00 AND `max_percentage` >= `min_percentage`)'
        );

        Schema::create('promotion_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->foreignId('from_academic_unit_id')->constrained('academic_units')->restrictOnDelete();
            $table->foreignId('to_academic_unit_id')->nullable()->constrained('academic_units')->nullOnDelete();
            $table->decimal('min_attendance_percentage', 5, 2)->default(75.00);
            $table->decimal('min_pass_percentage', 5, 2)->default(33.00);
            $table->boolean('is_auto_promote')->default(false);
            $table->timestamps();

            $table->unique(['academic_session_id', 'from_academic_unit_id'], 'pr_session_from_unit_unique');
        });

        DB::statement(
            'ALTER TABLE `promotion_rules` ADD CONSTRAINT `chk_pr_pct_bounds` CHECK (`min_attendance_percentage` >= 0.00 AND `min_attendance_percentage` <= 100.00 AND `min_pass_percentage` >= 0.00 AND `min_pass_percentage` <= 100.00)'
        );

        Schema::create('academic_calendar_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->string('title', 160);
            $table->enum('event_type', ['holiday', 'exam_window', 'ptm', 'event', 'vacation']);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_instructional_day')->default(false);
            $table->timestamps();

            $table->index(['academic_session_id', 'starts_on', 'campus_id'], 'ace_session_start_campus_idx');
        });

        DB::statement(
            'ALTER TABLE `academic_calendar_events` ADD CONSTRAINT `chk_ace_dates` CHECK (`ends_on` >= `starts_on`)'
        );

        Schema::create('academic_period_locks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->foreignId('term_id')->nullable()->constrained('terms')->nullOnDelete();
            $table->enum('lock_scope', ['attendance', 'marks', 'session_all']);
            $table->boolean('is_active')->default(true);
            $table->foreignId('locked_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('locked_at');
            $table->foreignId('unlocked_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('unlocked_at')->nullable();
            $table->text('unlock_reason')->nullable();
            $table->foreignId('unlock_approval_request_id')->nullable()->constrained('approval_requests')->nullOnDelete();
            $table->timestamps();

            $table->index(['academic_session_id', 'lock_scope', 'is_active'], 'apl_session_scope_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_period_locks');
        Schema::dropIfExists('academic_calendar_events');
        Schema::dropIfExists('promotion_rules');
        Schema::dropIfExists('grading_scale_bands');
        Schema::dropIfExists('grading_scales');
        Schema::dropIfExists('subject_group_items');
        Schema::dropIfExists('subject_groups');
        Schema::dropIfExists('subjects');
    }
};
