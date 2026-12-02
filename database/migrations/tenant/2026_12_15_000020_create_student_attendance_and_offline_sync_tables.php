<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Create Stage 8 Student Attendance & Offline PWA Sync Tables (Tenant DB).
 *
 * Safeguard #1:
 *  - `attendance_sessions` uses generated column `slot_scope_id` (`COALESCE(timetable_slot_id, 0)`)
 *    paired with `restrictOnDelete()` on `timetable_slot_id` so MySQL deduplicates NULL-slot daily
 *    sessions strictly.
 *  - Explicit MySQL 8.4 CHECK enforces daily<=>NULL slot and period<=>NOT NULL slot parity.
 *
 * AGENTS.md Rules 1 & 6: Isolated per-institution Tenant DB (zero tenant_id columns), no DDL transactions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('timetable_slot_id')->nullable()->constrained('timetable_slots')->restrictOnDelete();
            $table->unsignedBigInteger('slot_scope_id')->storedAs('COALESCE(`timetable_slot_id`, 0)');
            $table->enum('attendance_mode', ['daily', 'period']);
            $table->date('attendance_date');
            $table->foreignId('taken_by_user_id')->constrained('users')->restrictOnDelete();
            $table->boolean('is_finalized')->default(false);
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('finalized_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_locked')->default(false);
            $table->timestamps();

            $table->unique(
                ['section_id', 'attendance_date', 'attendance_mode', 'slot_scope_id'],
                'att_sess_sec_date_mode_slot_unique'
            );
            $table->index(['campus_id', 'attendance_date'], 'att_sess_campus_date_idx');
        });

        DB::connection($this->getConnection())->statement(
            "ALTER TABLE `attendance_sessions` ADD CONSTRAINT `att_sess_mode_slot_check` CHECK ((`attendance_mode` = 'daily' AND `timetable_slot_id` IS NULL) OR (`attendance_mode` = 'period' AND `timetable_slot_id` IS NOT NULL))"
        );

        Schema::create('attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('student_enrollment_id')->constrained('student_enrollments')->restrictOnDelete();
            $table->enum('status', ['present', 'absent', 'late', 'half_day', 'excused']);
            $table->string('remarks', 255)->nullable();
            $table->timestamps();

            $table->unique(['attendance_session_id', 'student_enrollment_id'], 'att_rec_sess_enroll_unique');
            $table->index(['student_enrollment_id', 'status'], 'att_rec_enroll_status_idx');
        });

        Schema::create('offline_sync_batches', function (Blueprint $table): void {
            $table->id();
            $table->char('client_sync_id', 36)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->char('payload_hash', 64);
            $table->unsignedSmallInteger('accepted_count')->default(0);
            $table->unsignedSmallInteger('rejected_count')->default(0);
            $table->json('conflict_details_json')->nullable();
            $table->timestamp('synced_at');
            $table->timestamps();

            $table->index(['user_id', 'synced_at'], 'osb_user_synced_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_sync_batches');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_sessions');
    }
};
