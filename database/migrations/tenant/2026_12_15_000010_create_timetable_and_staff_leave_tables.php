<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Create Stage 8 Timetable, Staff Leave, Staff Attendance & Substitution Tables (Tenant DB).
 *
 * Safeguard #1:
 *  - `substitution_assignments` uses stored generated column `active_assignment_flag`
 *    (`IF(status IN ('assigned', 'completed'), 1, NULL)`) so cancelled substitutions never block
 *    re-assignment while at most one active assignment exists per (slot, date).
 *  - Explicit MySQL 8.4 CHECK constraints validate day bounds, time order, date order, and distinct substitute.
 *
 * AGENTS.md Rules 1 & 6: Isolated per-institution Tenant DB (zero tenant_id columns), no DDL transactions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetable_slots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('staff_member_id')->constrained('staff_members')->restrictOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->unsignedTinyInteger('period_number');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('room_code', 32)->nullable();
            $table->timestamps();

            $table->unique(
                ['campus_id', 'academic_session_id', 'section_id', 'day_of_week', 'period_number'],
                'ts_campus_sess_sec_day_per_unique'
            );
            $table->index(['staff_member_id', 'day_of_week', 'starts_at'], 'ts_staff_day_time_idx');
            $table->index(['campus_id', 'academic_session_id', 'day_of_week', 'room_code'], 'ts_campus_sess_day_room_idx');
        });

        DB::connection($this->getConnection())->statement(
            'ALTER TABLE `timetable_slots` ADD CONSTRAINT `ts_day_of_week_check` CHECK (`day_of_week` BETWEEN 1 AND 7)'
        );
        DB::connection($this->getConnection())->statement(
            'ALTER TABLE `timetable_slots` ADD CONSTRAINT `ts_time_order_check` CHECK (`ends_at` > `starts_at`)'
        );

        Schema::create('staff_leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('staff_member_id')->constrained('staff_members')->restrictOnDelete();
            $table->string('leave_type', 32);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->text('reason')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('decision_notes', 255)->nullable();
            $table->timestamps();

            $table->index(['campus_id', 'status', 'starts_on', 'ends_on'], 'slr_campus_status_dates_idx');
            $table->index(['staff_member_id', 'starts_on', 'ends_on'], 'slr_staff_dates_idx');
        });

        DB::connection($this->getConnection())->statement(
            'ALTER TABLE `staff_leave_requests` ADD CONSTRAINT `slr_dates_check` CHECK (`ends_on` >= `starts_on`)'
        );

        Schema::create('staff_attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('staff_member_id')->constrained('staff_members')->restrictOnDelete();
            $table->date('attendance_date');
            $table->enum('status', ['present', 'absent', 'half_day', 'on_leave']);
            $table->string('remarks', 255)->nullable();
            $table->foreignId('marked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['staff_member_id', 'attendance_date'], 'sar_staff_date_unique');
            $table->index(['campus_id', 'attendance_date'], 'sar_campus_date_idx');
        });

        Schema::create('substitution_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('timetable_slot_id')->constrained('timetable_slots')->restrictOnDelete();
            $table->date('substitution_date');
            $table->foreignId('original_staff_id')->constrained('staff_members')->restrictOnDelete();
            $table->foreignId('substitute_staff_id')->constrained('staff_members')->restrictOnDelete();
            $table->foreignId('assigned_by_user_id')->constrained('users')->restrictOnDelete();
            $table->json('score_snapshot_json')->nullable();
            $table->enum('status', ['assigned', 'completed', 'cancelled'])->default('assigned');
            $table->unsignedTinyInteger('active_assignment_flag')->storedAs("IF(`status` IN ('assigned', 'completed'), 1, NULL)");
            $table->timestamps();

            $table->unique(
                ['timetable_slot_id', 'substitution_date', 'active_assignment_flag'],
                'sub_slot_date_active_unique'
            );
            $table->index(['substitute_staff_id', 'substitution_date'], 'sub_staff_date_idx');
        });

        DB::connection($this->getConnection())->statement(
            'ALTER TABLE `substitution_assignments` ADD CONSTRAINT `sub_distinct_staff_check` CHECK (`substitute_staff_id` <> `original_staff_id`)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('substitution_assignments');
        Schema::dropIfExists('staff_attendance_records');
        Schema::dropIfExists('staff_leave_requests');
        Schema::dropIfExists('timetable_slots');
    }
};
