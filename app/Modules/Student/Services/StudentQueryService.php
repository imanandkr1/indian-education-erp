<?php

declare(strict_types=1);

namespace App\Modules\Student\Services;

use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\Academic\Services\SubjectAllocationService;
use App\Modules\IAM\Services\PiiRevealService;
use App\Modules\Student\Models\Tenant\Guardian;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Models\Tenant\StudentEnrollment;
use App\Support\Security\BlindIndexService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Read/lookup + sibling family linkage service for Student & Guardian records.
 */
class StudentQueryService
{
    public function __construct(
        private readonly BlindIndexService $blindIndexService,
        private readonly PiiRevealService $piiRevealService,
        private readonly AcademicLookupService $academicLookupService,
        private readonly SubjectAllocationService $subjectAllocationService,
    ) {}

    public function findByApaarId(string $apaarId): ?Student
    {
        $hash = $this->blindIndexService->generateHex($apaarId);

        return Student::query()->where('apaar_id_hash', $hash)->first();
    }

    public function assignApaarId(Student $student, ?string $apaarId): Student
    {
        if ($apaarId === null || trim($apaarId) === '') {
            $student->update(['apaar_id' => null, 'apaar_id_hash' => null]);

            return $student->refresh();
        }

        $canonical = trim($apaarId);
        $hash = $this->blindIndexService->generateHex($canonical);

        $student->update([
            'apaar_id' => $canonical,
            'apaar_id_hash' => $hash,
        ]);

        return $student->refresh();
    }

    /**
     * Link a Student to a Guardian (creating or deduplicating Guardian by primary_phone).
     *
     * @param  array<string, mixed>  $guardianAttributes
     */
    public function linkOrCreateGuardian(
        Student $student,
        array $guardianAttributes,
        string $relationship = 'father',
        bool $isPrimaryPayer = true,
        bool $isEmergencyContact = true,
    ): Guardian {
        $phone = trim((string) ($guardianAttributes['primary_phone'] ?? ''));
        if ($phone === '') {
            throw new InvalidArgumentException('Guardian primary_phone is required.');
        }

        return DB::connection('tenant')->transaction(function () use (
            $student,
            $guardianAttributes,
            $phone,
            $relationship,
            $isPrimaryPayer,
            $isEmergencyContact,
        ): Guardian {
            /** @var Guardian $guardian */
            $guardian = Guardian::query()->firstOrCreate(
                ['primary_phone' => $phone],
                [
                    'user_id' => $guardianAttributes['user_id'] ?? null,
                    'full_name' => (string) $guardianAttributes['full_name'],
                    'alternate_phone' => $guardianAttributes['alternate_phone'] ?? null,
                    'email' => $guardianAttributes['email'] ?? null,
                    'address_line' => $guardianAttributes['address_line'] ?? null,
                    'occupation' => $guardianAttributes['occupation'] ?? null,
                ],
            );

            $student->guardians()->syncWithoutDetaching([
                $guardian->id => [
                    'relationship' => $relationship,
                    'is_primary_payer' => $isPrimaryPayer,
                    'is_emergency_contact' => $isEmergencyContact,
                ],
            ]);

            return $guardian->refresh();
        });
    }

    /**
     * Return linked children for a Guardian user with masked PII defaults.
     *
     * @return list<array<string, mixed>>
     */
    public function linkedChildrenSummaryForUser(int $userId): array
    {
        /** @var Guardian|null $guardian */
        $guardian = Guardian::query()->where('user_id', $userId)->first();
        if (!$guardian instanceof Guardian) {
            return [];
        }

        $activeSessionId = $this->academicLookupService->activeSessionId();
        $students = $guardian->students()->with(['enrollments' => function ($q) use ($activeSessionId): void {
            if ($activeSessionId !== null) {
                $q->where('academic_session_id', $activeSessionId);
            }
        }])->orderBy('full_name')->get();

        return $students->map(function (Student $student): array {
            /** @var StudentEnrollment|null $currentEnrollment */
            $currentEnrollment = $student->enrollments->first();
            $unit = $currentEnrollment ? $this->academicLookupService->resolveUnitById((int) $currentEnrollment->academic_unit_id) : null;
            $section = $currentEnrollment ? $this->academicLookupService->findSectionSummary((int) $currentEnrollment->section_id) : null;

            return [
                'student_id' => (int) $student->id,
                'admission_number' => $student->admission_number,
                'sr_number' => $student->sr_number,
                'full_name' => $student->full_name,
                'lifecycle_state' => (string) $student->lifecycle_state,
                'apaar_id_masked' => $this->piiRevealService->maskValue('apaar_id', $student->apaar_id),
                'enrollment' => $currentEnrollment ? [
                    'student_enrollment_id' => (int) $currentEnrollment->id,
                    'campus_id' => (int) $currentEnrollment->campus_id,
                    'academic_session_id' => (int) $currentEnrollment->academic_session_id,
                    'academic_unit_name' => $unit['name'] ?? null,
                    'section_name' => $section['name'] ?? null,
                    'roll_number' => $currentEnrollment->roll_number,
                    'enrollment_status' => $currentEnrollment->enrollment_status,
                    'subjects' => $this->subjectAllocationService->listForEnrollment((int) $currentEnrollment->id),
                ] : null,
            ];
        })->values()->all();
    }

    public function guardianOwnsStudent(int $userId, int $studentId): bool
    {
        /** @var Guardian|null $guardian */
        $guardian = Guardian::query()->where('user_id', $userId)->first();
        if (!$guardian instanceof Guardian) {
            return false;
        }

        return $guardian->students()->where('students.id', $studentId)->exists();
    }

    public function findGuardianIdForUser(int $userId): ?int
    {
        $id = Guardian::query()->where('user_id', $userId)->value('id');

        return $id !== null ? (int) $id : null;
    }

    public function findStudentIdForUser(int $userId): ?int
    {
        $id = Student::query()->where('user_id', $userId)->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * Minimal non-PII roster strictly for Teacher Offline Attendance PWA.
     * NEVER includes phone, email, address, APAAR, BPL, social_category, or fee fields.
     *
     * @param  list<int>  $sectionIds
     * @return array<int, list<array{student_enrollment_id: int, student_id: int, roll_number: string|null, full_name: string}>>
     */
    public function minimalOfflineRosterBySection(array $sectionIds, int $sessionId): array
    {
        if ($sectionIds === []) {
            return [];
        }

        $enrollments = StudentEnrollment::query()
            ->with(['student:id,full_name'])
            ->whereIn('section_id', $sectionIds)
            ->where('academic_session_id', $sessionId)
            ->where('enrollment_status', 'active')
            ->whereHas('student')
            ->orderByRaw('LPAD(COALESCE(roll_number, ""), 12, "0") ASC')
            ->orderBy('id')
            ->get();

        $grouped = [];
        foreach ($sectionIds as $sid) {
            $grouped[(int) $sid] = [];
        }

        foreach ($enrollments as $enr) {
            if ($enr->student === null) {
                continue;
            }

            $grouped[(int) $enr->section_id][] = [
                'student_enrollment_id' => (int) $enr->id,
                'student_id' => (int) $enr->student_id,
                'roll_number' => $enr->roll_number,
                'full_name' => $enr->student->full_name,
            ];
        }

        return $grouped;
    }

    /**
     * @return list<int>
     */
    public function validActiveEnrollmentIdsForSection(int $sectionId, int $sessionId): array
    {
        return StudentEnrollment::query()
            ->where('section_id', $sectionId)
            ->where('academic_session_id', $sessionId)
            ->where('enrollment_status', 'active')
            ->whereHas('student')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @return array{student_enrollment_id: int, student_id: int, campus_id: int, academic_session_id: int, academic_unit_id: int, section_id: int, roll_number: string|null, full_name: string}|null
     */
    public function findEnrollmentSummary(int $studentEnrollmentId): ?array
    {
        /** @var StudentEnrollment|null $enr */
        $enr = StudentEnrollment::query()->with('student:id,full_name')->find($studentEnrollmentId);
        if ($enr === null || $enr->student === null) {
            return null;
        }

        return [
            'student_enrollment_id' => (int) $enr->id,
            'student_id' => (int) $enr->student_id,
            'campus_id' => (int) $enr->campus_id,
            'academic_session_id' => (int) $enr->academic_session_id,
            'academic_unit_id' => (int) $enr->academic_unit_id,
            'section_id' => (int) $enr->section_id,
            'roll_number' => $enr->roll_number,
            'full_name' => $enr->student->full_name,
        ];
    }

    /**
     * @return array{student_enrollment_id: int, campus_id: int, academic_session_id: int, academic_unit_id: int, section_id: int}|null
     */
    public function activeEnrollmentForStudent(int $studentId, ?int $sessionId = null): ?array
    {
        $resolvedSessionId = $sessionId ?? $this->academicLookupService->activeSessionId();
        if ($resolvedSessionId === null) {
            return null;
        }

        /** @var StudentEnrollment|null $enr */
        $enr = StudentEnrollment::query()
            ->where('student_id', $studentId)
            ->where('academic_session_id', $resolvedSessionId)
            ->first();

        if ($enr === null) {
            return null;
        }

        return [
            'student_enrollment_id' => (int) $enr->id,
            'campus_id' => (int) $enr->campus_id,
            'academic_session_id' => (int) $enr->academic_session_id,
            'academic_unit_id' => (int) $enr->academic_unit_id,
            'section_id' => (int) $enr->section_id,
        ];
    }
}
