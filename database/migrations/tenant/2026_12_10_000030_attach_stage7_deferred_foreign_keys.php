<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attach deferred foreign keys planned in Stage 5 & Stage 6 now that Stage 7
 * staff_members, guardians, and students tables exist:
 *  - sections.class_teacher_staff_id -> staff_members.id
 *  - parental_consents.guardian_id -> guardians.id
 *  - parental_consents.student_id -> students.id
 *
 * AGENTS.md Rule 6: Never wrap DDL in DB::transaction().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sections', function (Blueprint $table): void {
            $table->foreign('class_teacher_staff_id', 'sec_class_teacher_fk')
                ->references('id')
                ->on('staff_members')
                ->nullOnDelete();
        });

        Schema::table('parental_consents', function (Blueprint $table): void {
            $table->foreign('guardian_id', 'pc_guardian_fk')
                ->references('id')
                ->on('guardians')
                ->cascadeOnDelete();

            $table->foreign('student_id', 'pc_student_fk')
                ->references('id')
                ->on('students')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('parental_consents', function (Blueprint $table): void {
            $table->dropForeign('pc_student_fk');
            $table->dropForeign('pc_guardian_fk');
        });

        Schema::table('sections', function (Blueprint $table): void {
            $table->dropForeign('sec_class_teacher_fk');
        });
    }
};
