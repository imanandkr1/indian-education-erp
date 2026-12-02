<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Stage 7 Staff Tables (Tenant DB):
 * staff_departments, staff_members, staff_qualifications, staff_subject_allocations.
 *
 * AGENTS.md Rules 1, 3, 4, 6:
 *  - Isolated per-institution Tenant DB (zero tenant_id columns).
 *  - Encrypted monetary salaries stored strictly in TEXT columns (EncryptedPaisaCast), never BIGINT/FLOAT.
 *  - Encrypted PAN paired with CHAR(64) HMAC-SHA256 blind index (`pan_number_hash`).
 *  - Never wrap DDL in DB::transaction().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_departments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $table->string('code', 32)->unique();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('staff_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('primary_campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('staff_department_id')->nullable()->constrained('staff_departments')->nullOnDelete();
            $table->string('staff_code', 40)->unique();
            $table->string('full_name', 160);
            $table->string('designation', 100);
            $table->enum('staff_category', ['teaching', 'non_teaching']);
            $table->date('joining_on');
            $table->enum('status', ['active', 'on_leave', 'resigned', 'terminated'])->default('active');
            $table->string('phone', 20)->nullable();
            $table->string('email', 160)->nullable();
            $table->text('pan_number')->nullable();
            $table->char('pan_number_hash', 64)->nullable()->unique();
            $table->text('bank_account_number')->nullable();
            $table->text('ifsc_code')->nullable();
            $table->text('encrypted_base_salary_paisa')->nullable();
            $table->text('encrypted_allowances_paisa')->nullable();
            $table->text('encrypted_gross_salary_paisa')->nullable();
            $table->string('photo_s3_path', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['primary_campus_id', 'status'], 'sm_campus_status_idx');
        });

        Schema::create('staff_qualifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_member_id')->constrained('staff_members')->cascadeOnDelete();
            $table->string('degree', 100);
            $table->string('institution_name', 160);
            $table->unsignedSmallInteger('completion_year')->nullable();
            $table->timestamps();
        });

        Schema::create('staff_subject_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('staff_member_id')->constrained('staff_members')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->boolean('is_class_teacher')->default(false);
            $table->timestamps();

            $table->unique(
                ['academic_session_id', 'staff_member_id', 'section_id', 'subject_id'],
                'ssa_sess_staff_sec_subj_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_subject_allocations');
        Schema::dropIfExists('staff_qualifications');
        Schema::dropIfExists('staff_members');
        Schema::dropIfExists('staff_departments');
    }
};
