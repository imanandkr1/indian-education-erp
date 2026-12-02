<?php

declare(strict_types=1);

namespace App\Modules\Student\Actions;

use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\Academic\Services\SubjectAllocationService;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\IAM\Services\ConsentService;
use App\Modules\Platform\Services\CampusQueryService;
use App\Modules\Student\Events\StudentAdmitted;
use App\Modules\Student\Models\Tenant\AdmissionApplication;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Models\Tenant\StudentEnrollment;
use App\Modules\Student\Services\NumberSequenceService;
use App\Modules\Student\Services\StudentQueryService;
use App\Modules\Student\States\ActiveState;
use App\Support\Security\BlindIndexService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Transactional admission confirmation creating Student (Admitted -> Active),
 * StudentEnrollment, deduplicated sibling Guardian linkage, initial SubjectEnrollments,
 * default DPDP ParentalConsent, and SHA-256 AuditLog inside DB::transaction().
 */
class AdmitStudentAction
{
    public function __construct(
        private readonly NumberSequenceService $sequenceService,
        private readonly CampusQueryService $campusQueryService,
        private readonly AcademicLookupService $academicLookupService,
        private readonly SubjectAllocationService $subjectAllocationService,
        private readonly StudentQueryService $studentQueryService,
        private readonly ConsentService $consentService,
        private readonly BlindIndexService $blindIndexService,
        private readonly AuditChainService $auditChainService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(
        array $data,
        int $actorUserId,
        ?string $actorRole = null,
        ?AdmissionApplication $application = null,
    ): Student {
        foreach (array_keys($data) as $key) {
            if (preg_match('/aadhaa?r|uidai/i', (string) $key) === 1) {
                throw new InvalidArgumentException("Raw Aadhaar attribute [{$key}] is strictly prohibited (ADR-004).");
            }
        }

        $campusId = (int) ($data['campus_id'] ?? ($application !== null ? $application->campus_id : 0));
        if (!$this->campusQueryService->isActiveCampus($campusId)) {
            throw new InvalidArgumentException("Target campus [{$campusId}] is inactive or invalid.");
        }

        $sessionId = (int) ($data['academic_session_id'] ?? ($application !== null ? $application->academic_session_id : 0));
        $unitId = (int) ($data['academic_unit_id'] ?? ($application !== null ? $application->academic_unit_id : 0));
        $sectionId = (int) ($data['section_id'] ?? 0);

        $section = $this->academicLookupService->findSectionSummary($sectionId);
        if (
            $section === null
            || $section['campus_id'] !== $campusId
            || $section['academic_session_id'] !== $sessionId
            || $section['academic_unit_id'] !== $unitId
        ) {
            throw new InvalidArgumentException("Section [{$sectionId}] does not belong to campus [{$campusId}], session [{$sessionId}], and unit [{$unitId}].");
        }

        return DB::connection('tenant')->transaction(function () use (
            $data,
            $campusId,
            $sessionId,
            $unitId,
            $sectionId,
            $actorUserId,
            $actorRole,
            $application,
        ): Student {
            $admissionNo = isset($data['admission_number']) && trim((string) $data['admission_number']) !== ''
                ? trim((string) $data['admission_number'])
                : $this->sequenceService->nextAdmissionNumber();

            $srNo = isset($data['sr_number']) && trim((string) $data['sr_number']) !== ''
                ? trim((string) $data['sr_number'])
                : $this->sequenceService->nextSrNumber();

            $apaar = isset($data['apaar_id']) && trim((string) $data['apaar_id']) !== ''
                ? trim((string) $data['apaar_id'])
                : null;
            $apaarHash = $apaar !== null ? $this->blindIndexService->generateHex($apaar) : null;
            $joinDate = (string) ($data['effective_join_on'] ?? now()->toDateString());

            /** @var Student $student */
            $student = Student::query()->create([
                'primary_campus_id' => $campusId,
                'user_id' => $data['user_id'] ?? null,
                'admission_number' => $admissionNo,
                'sr_number' => $srNo,
                'full_name' => (string) ($data['full_name'] ?? ($application !== null ? $application->student_name : '')),
                'date_of_birth' => $data['date_of_birth'] ?? ($application !== null ? $application->date_of_birth->toDateString() : now()->subYears(6)->toDateString()),
                'gender' => $data['gender'] ?? ($application !== null ? $application->gender : 'male'),
                'apaar_id' => $apaar,
                'apaar_id_hash' => $apaarHash,
                'apaar_verified_at' => ($apaar !== null && !empty($data['apaar_verified'])) ? now() : null,
                'udise_pen' => isset($data['udise_pen']) && trim((string) $data['udise_pen']) !== '' ? trim((string) $data['udise_pen']) : null,
                'udise_pen_verified_at' => !empty($data['udise_pen_verified']) ? now() : null,
                'social_category' => $data['social_category'] ?? null,
                'bpl_status' => $data['bpl_status'] ?? null,
                'blood_group' => $data['blood_group'] ?? null,
                'effective_join_on' => $joinDate,
            ]);

            $student->lifecycle_state->transitionTo(ActiveState::class);

            /** @var StudentEnrollment $enrollment */
            $enrollment = StudentEnrollment::query()->create([
                'student_id' => $student->id,
                'campus_id' => $campusId,
                'academic_session_id' => $sessionId,
                'academic_unit_id' => $unitId,
                'section_id' => $sectionId,
                'roll_number' => isset($data['roll_number']) && trim((string) $data['roll_number']) !== '' ? trim((string) $data['roll_number']) : null,
                'enrollment_status' => 'active',
                'enrolled_on' => $joinDate,
            ]);

            $guardianPhone = trim((string) ($data['guardian_phone'] ?? ($application !== null ? $application->guardian_phone : '')));
            if ($guardianPhone !== '') {
                $guardian = $this->studentQueryService->linkOrCreateGuardian(
                    student: $student,
                    guardianAttributes: [
                        'user_id' => $data['guardian_user_id'] ?? null,
                        'full_name' => (string) ($data['guardian_name'] ?? ($application !== null ? $application->guardian_name : 'Guardian')),
                        'primary_phone' => $guardianPhone,
                        'email' => $data['guardian_email'] ?? ($application !== null ? $application->guardian_email : null),
                        'address_line' => $data['guardian_address'] ?? null,
                        'occupation' => $data['guardian_occupation'] ?? null,
                    ],
                    relationship: (string) ($data['relationship'] ?? ($application !== null ? $application->relationship : 'father')),
                    isPrimaryPayer: true,
                    isEmergencyContact: true,
                );

                $this->consentService->recordConsent(
                    guardianId: (int) $guardian->id,
                    studentId: (int) $student->id,
                    consentCategory: 'core_school_records',
                    channel: 'portal_processing',
                    isGranted: true,
                    purposeText: 'Academic enrollment, attendance tracking, and statutory school registers.',
                    policyVersion: '2026.1',
                    verificationMethod: 'admission_form',
                    actorUserId: $actorUserId,
                    actorRole: $actorRole,
                    campusId: $campusId,
                );
            }

            if (isset($data['subject_ids']) && is_array($data['subject_ids'])) {
                /** @var list<int> $subjectIds */
                $subjectIds = array_map('intval', $data['subject_ids']);
                $this->subjectAllocationService->allocateSubjects((int) $enrollment->id, $subjectIds);
            } else {
                $subjectGroupId = isset($data['subject_group_id']) ? (int) $data['subject_group_id'] : null;
                $this->subjectAllocationService->allocateDefaultForUnit((int) $enrollment->id, $unitId, $subjectGroupId);
            }

            if ($application !== null) {
                $application->update(['status' => 'approved']);
            }

            $this->auditChainService->recordTenantAudit(
                eventType: 'student_admitted',
                payload: [
                    'student_id' => (int) $student->id,
                    'admission_number' => $admissionNo,
                    'sr_number' => $srNo,
                    'student_enrollment_id' => (int) $enrollment->id,
                    'academic_session_id' => $sessionId,
                    'academic_unit_id' => $unitId,
                    'section_id' => $sectionId,
                ],
                actorUserId: $actorUserId,
                actorRole: $actorRole,
                campusId: $campusId,
                auditableType: Student::class,
                auditableId: (int) $student->id,
            );

            event(new StudentAdmitted(
                studentId: (int) $student->id,
                primaryCampusId: $campusId,
                studentEnrollmentId: (int) $enrollment->id,
                admissionNumber: $admissionNo,
            ));

            return $student->refresh();
        });
    }
}
