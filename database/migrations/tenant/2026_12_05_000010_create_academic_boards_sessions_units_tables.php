<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Create Stage 6 Academic Foundation Tables (Tenant DB):
 * boards, academic_sessions, terms, academic_units, sections.
 *
 * AGENTS.md Rules 1, 3, 6:
 *  - Isolated per-institution Tenant DB (zero tenant_id columns).
 *  - Never wrap DDL inside DB::transaction().
 *  - sections.class_teacher_staff_id is an indexed unsignedBigInteger with FK deferred until Stage 7 (staff_members).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boards', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->enum('board_type', ['cbse', 'icse', 'state', 'ib', 'university', 'autonomous']);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('academic_sessions', function (Blueprint $table): void {
            $table->id();
            $table->string('session_code', 32)->unique();
            $table->string('name', 80);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_current')->default(false)->index();
            $table->boolean('is_locked')->default(false);
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->index(['starts_on', 'ends_on'], 'as_dates_idx');
        });

        DB::statement(
            'ALTER TABLE `academic_sessions` ADD CONSTRAINT `chk_academic_sessions_dates` CHECK (`ends_on` > `starts_on`)'
        );

        Schema::create('terms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->string('name', 80);
            $table->enum('term_type', ['annual', 'term', 'quarter', 'semester', 'trimester']);
            $table->unsignedTinyInteger('display_order');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_locked')->default(false);
            $table->timestamps();

            $table->unique(['academic_session_id', 'display_order'], 'terms_session_order_unique');
        });

        DB::statement(
            'ALTER TABLE `terms` ADD CONSTRAINT `chk_terms_dates` CHECK (`ends_on` >= `starts_on`)'
        );

        Schema::create('academic_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('board_id')->nullable()->constrained('boards')->nullOnDelete();
            $table->foreignId('parent_unit_id')->nullable()->constrained('academic_units')->nullOnDelete();
            $table->enum('unit_type', ['class', 'programme', 'diploma', 'certificate'])->default('class');
            $table->string('code', 32)->unique();
            $table->string('name', 100);
            $table->unsignedSmallInteger('display_order');
            $table->boolean('is_terminal')->default(false);
            $table->timestamps();

            $table->index(['unit_type', 'display_order'], 'au_type_order_idx');
        });

        Schema::create('sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('academic_unit_id')->constrained('academic_units')->restrictOnDelete();
            $table->string('name', 40);
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->unsignedBigInteger('class_teacher_staff_id')->nullable()->index('sec_class_teacher_idx');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['campus_id', 'academic_session_id', 'academic_unit_id', 'name'], 'sec_campus_sess_unit_name_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sections');
        Schema::dropIfExists('academic_units');
        Schema::dropIfExists('terms');
        Schema::dropIfExists('academic_sessions');
        Schema::dropIfExists('boards');
    }
};
