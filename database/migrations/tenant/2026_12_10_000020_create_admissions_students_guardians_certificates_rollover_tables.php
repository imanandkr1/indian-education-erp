<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Stage 7 Student, Admission, Guardian, Certificate, Import & Rollover Tables (Tenant DB):
 * admission_enquiries, admission_applications, students, student_enrollments,
 * subject_enrollments, guardians, guardian_student, student_documents,
 * certificate_templates, certificate_issues, session_rollover_batches,
 * student_import_batches, student_import_row_errors.
 *
 * Safeguard #1: subject_enrollments uses a generated stored column `term_scope_id`
 * (`COALESCE(term_id, 0)`) in its composite UNIQUE index so MySQL prevents duplicate
 * annual (`term_id IS NULL`) subject enrollments cleanly.
 *
 * AGENTS.md Rules 1, 3, 4, 6: Zero raw Aadhaar, zero tenant_id, no DDL transactions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_enquiries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('target_academic_unit_id')->constrained('academic_units')->restrictOnDelete();
            $table->string('student_name', 160);
            $table->string('guardian_name', 160);
            $table->string('guardian_phone', 20);
            $table->string('guardian_email', 160)->nullable();
            $table->enum('status', ['new', 'follow_up', 'converted', 'closed'])->default('new');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['campus_id', 'academic_session_id', 'status'], 'ae_campus_sess_status_idx');
        });

        Schema::create('admission_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('academic_unit_id')->constrained('academic_units')->restrictOnDelete();
            $table->foreignId('admission_enquiry_id')->nullable()->constrained('admission_enquiries')->nullOnDelete();
            $table->string('application_number', 40)->unique();
            $table->string('student_name', 160);
            $table->date('date_of_birth');
            $table->enum('gender', ['male', 'female', 'other']);
            $table->string('guardian_name', 160);
            $table->string('guardian_phone', 20);
            $table->string('guardian_email', 160)->nullable();
            $table->enum('relationship', ['father', 'mother', 'legal_guardian', 'other'])->default('father');
            $table->enum('status', ['draft', 'submitted', 'verified', 'approved', 'rejected'])->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['campus_id', 'status'], 'aa_campus_status_idx');
        });

        Schema::create('students', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('primary_campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('admission_number', 40)->unique();
            $table->string('sr_number', 40)->unique();
            $table->string('lifecycle_state', 32)->default('admitted');
            $table->string('full_name', 160);
            $table->date('date_of_birth');
            $table->enum('gender', ['male', 'female', 'other']);
            $table->string('photo_s3_path', 255)->nullable();
            $table->text('apaar_id')->nullable();
            $table->char('apaar_id_hash', 64)->nullable()->unique();
            $table->timestamp('apaar_verified_at')->nullable();
            $table->string('udise_pen', 24)->nullable()->unique();
            $table->timestamp('udise_pen_verified_at')->nullable();
            $table->enum('social_category', ['general', 'sc', 'st', 'obc', 'ews'])->nullable();
            $table->boolean('bpl_status')->nullable();
            $table->string('blood_group', 5)->nullable();
            $table->date('effective_join_on');
            $table->date('effective_leaving_on')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['primary_campus_id', 'lifecycle_state'], 'stu_campus_state_idx');
        });

        Schema::create('student_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('academic_unit_id')->constrained('academic_units')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->string('roll_number', 20)->nullable();
            $table->enum('enrollment_status', ['active', 'promoted', 'detained', 'transferred', 'graduated'])->default('active');
            $table->date('enrolled_on');
            $table->date('closed_on')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'academic_session_id'], 'se_student_session_unique');
            $table->index(['campus_id', 'academic_session_id', 'section_id'], 'se_campus_sess_sec_idx');
        });

        Schema::create('subject_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_enrollment_id')->constrained('student_enrollments')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('term_id')->nullable()->constrained('terms')->restrictOnDelete();
            $table->unsignedBigInteger('term_scope_id')->storedAs('COALESCE(term_id, 0)');
            $table->enum('enrollment_type', ['core', 'elective', 'additional'])->default('core');
            $table->enum('status', ['active', 'dropped', 'completed'])->default('active');
            $table->timestamps();

            $table->unique(
                ['student_enrollment_id', 'subject_id', 'term_scope_id'],
                'sub_enr_enrollment_subj_term_unique'
            );
            $table->index(['subject_id', 'status'], 'sub_enr_subj_status_idx');
        });

        Schema::create('guardians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('full_name', 160);
            $table->string('primary_phone', 20);
            $table->string('alternate_phone', 20)->nullable();
            $table->string('email', 160)->nullable();
            $table->string('address_line', 255)->nullable();
            $table->string('occupation', 100)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('primary_phone', 'grd_primary_phone_idx');
            $table->index('user_id', 'grd_user_idx');
        });

        Schema::create('guardian_student', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guardian_id')->constrained('guardians')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->enum('relationship', ['father', 'mother', 'legal_guardian', 'other'])->default('father');
            $table->boolean('is_primary_payer')->default(false);
            $table->boolean('is_emergency_contact')->default(false);
            $table->timestamps();

            $table->unique(['guardian_id', 'student_id'], 'gs_guardian_student_unique');
        });

        Schema::create('student_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('document_type', 60);
            $table->string('original_filename', 180);
            $table->string('s3_path', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size_bytes');
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'document_type'], 'sd_student_type_idx');
        });

        Schema::create('certificate_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->enum('certificate_type', ['tc', 'bonafide', 'character', 'id_card']);
            $table->longText('html_template');
            $table->string('locale', 10)->default('en');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('certificate_issues', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('student_enrollment_id')->constrained('student_enrollments')->restrictOnDelete();
            $table->foreignId('certificate_template_id')->constrained('certificate_templates')->restrictOnDelete();
            $table->string('serial_number', 64)->unique();
            $table->char('verification_token', 64)->unique();
            $table->enum('status', ['issued', 'cancelled', 'reissued'])->default('issued');
            $table->string('s3_path', 255);
            $table->foreignId('issued_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('issued_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('approval_request_id')->nullable()->constrained('approval_requests')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'status'], 'ci_student_status_idx');
        });

        Schema::create('session_rollover_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('target_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $table->string('bus_batch_id', 64)->nullable();
            $table->unsignedInteger('promoted_count')->default(0);
            $table->unsignedInteger('detained_count')->default(0);
            $table->unsignedInteger('alumni_count')->default(0);
            $table->bigInteger('arrears_carried_paisa')->default(0);
            $table->enum('status', ['dry_run', 'executing', 'completed', 'failed'])->default('dry_run');
            $table->foreignId('executed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['source_session_id', 'target_session_id'], 'srb_sessions_idx');
        });

        Schema::create('student_import_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('original_filename', 180);
            $table->string('s3_path', 255);
            $table->string('bus_batch_id', 64)->nullable();
            $table->enum('status', ['dry_run_pending', 'dry_run_passed', 'dry_run_failed', 'committing', 'completed', 'failed'])->default('dry_run_pending');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->string('error_report_s3_path', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('student_import_row_errors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_import_batch_id')->constrained('student_import_batches')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('column_name', 64)->nullable();
            $table->string('error_code', 64);
            $table->string('error_message', 255);
            $table->timestamps();

            $table->index(['student_import_batch_id', 'row_number'], 'sire_batch_row_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_import_row_errors');
        Schema::dropIfExists('student_import_batches');
        Schema::dropIfExists('session_rollover_batches');
        Schema::dropIfExists('certificate_issues');
        Schema::dropIfExists('certificate_templates');
        Schema::dropIfExists('student_documents');
        Schema::dropIfExists('guardian_student');
        Schema::dropIfExists('guardians');
        Schema::dropIfExists('subject_enrollments');
        Schema::dropIfExists('student_enrollments');
        Schema::dropIfExists('students');
        Schema::dropIfExists('admission_applications');
        Schema::dropIfExists('admission_enquiries');
    }
};
