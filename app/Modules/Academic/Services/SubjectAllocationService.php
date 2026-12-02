<?php

declare(strict_types=1);

namespace App\Modules\Academic\Services;

use App\Modules\Academic\Models\Tenant\SubjectEnrollment;
use App\Modules\Academic\Models\Tenant\SubjectGroup;
use Illuminate\Support\Facades\DB;

/**
 * Cross-module contract allocating SubjectEnrollments per StudentEnrollment + optional Term.
 */
class SubjectAllocationService
{
    /**
     * Expand subjects from a SubjectGroup (or first active mandatory group for the unit)
     * onto a student enrollment without duplicating existing annual/term subject rows.
     */
    public function allocateDefaultForUnit(
        int $studentEnrollmentId,
        int $academicUnitId,
        ?int $subjectGroupId = null,
        ?int $termId = null,
    ): int {
        $group = $subjectGroupId !== null
            ? SubjectGroup::query()->with('items')->where('id', $subjectGroupId)->first()
            : SubjectGroup::query()
                ->with('items')
                ->where('academic_unit_id', $academicUnitId)
                ->where('is_active', true)
                ->orderBy('id')
                ->first();

        if ($group === null) {
            return 0;
        }

        $created = 0;

        DB::connection('tenant')->transaction(function () use ($studentEnrollmentId, $group, $termId, &$created): void {
            foreach ($group->items as $item) {
                if (!$item->is_mandatory) {
                    continue;
                }

                $termScopeId = $termId ?? 0;
                $exists = SubjectEnrollment::query()
                    ->where('student_enrollment_id', $studentEnrollmentId)
                    ->where('subject_id', $item->subject_id)
                    ->where('term_scope_id', $termScopeId)
                    ->exists();

                if ($exists) {
                    continue;
                }

                SubjectEnrollment::query()->create([
                    'student_enrollment_id' => $studentEnrollmentId,
                    'subject_id' => $item->subject_id,
                    'term_id' => $termId,
                    'enrollment_type' => 'core',
                    'status' => 'active',
                ]);
                $created++;
            }
        });

        return $created;
    }

    /**
     * Allocate explicit subjects to a student enrollment cleanly.
     *
     * @param  list<int>  $subjectIds
     */
    public function allocateSubjects(
        int $studentEnrollmentId,
        array $subjectIds,
        ?int $termId = null,
        string $enrollmentType = 'core',
    ): int {
        $created = 0;
        $termScopeId = $termId ?? 0;

        DB::connection('tenant')->transaction(function () use ($studentEnrollmentId, $subjectIds, $termId, $termScopeId, $enrollmentType, &$created): void {
            foreach (array_values(array_unique($subjectIds)) as $subjectId) {
                $exists = SubjectEnrollment::query()
                    ->where('student_enrollment_id', $studentEnrollmentId)
                    ->where('subject_id', $subjectId)
                    ->where('term_scope_id', $termScopeId)
                    ->exists();

                if ($exists) {
                    continue;
                }

                SubjectEnrollment::query()->create([
                    'student_enrollment_id' => $studentEnrollmentId,
                    'subject_id' => $subjectId,
                    'term_id' => $termId,
                    'enrollment_type' => $enrollmentType,
                    'status' => 'active',
                ]);
                $created++;
            }
        });

        return $created;
    }

    /**
     * @return list<array{subject_id: int, subject_code: string, subject_name: string, enrollment_type: string, status: string, term_id: int|null}>
     */
    public function listForEnrollment(int $studentEnrollmentId): array
    {
        return SubjectEnrollment::query()
            ->with('subject')
            ->where('student_enrollment_id', $studentEnrollmentId)
            ->orderBy('id')
            ->get()
            ->map(static fn (SubjectEnrollment $row): array => [
                'subject_id' => (int) $row->subject_id,
                'subject_code' => (string) $row->subject->code,
                'subject_name' => (string) $row->subject->name,
                'enrollment_type' => $row->enrollment_type,
                'status' => $row->status,
                'term_id' => $row->term_id,
            ])
            ->values()
            ->all();
    }
}
