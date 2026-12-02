<?php

declare(strict_types=1);

namespace App\Modules\Staff\Services;

use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\Academic\Services\SectionService;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Staff\Events\StaffAllocationUpdated;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Modules\Staff\Models\Tenant\StaffSubjectAllocation;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Coordinates teaching workload assignments (`staff_subject_allocations`) and
 * populates deferred FK `sections.class_teacher_staff_id` cleanly via SectionService.
 */
class StaffAllocationService
{
    public function __construct(
        private readonly SectionService $sectionService,
        private readonly AcademicLookupService $academicLookupService,
        private readonly AuditChainService $auditChainService,
    ) {}

    public function assignSubjectAndOptionalClassTeacher(
        int $campusId,
        int $academicSessionId,
        int $staffMemberId,
        int $sectionId,
        int $subjectId,
        bool $isClassTeacher = false,
        ?int $actorUserId = null,
        ?string $actorRole = null,
    ): StaffSubjectAllocation {
        $section = $this->academicLookupService->findSectionSummary($sectionId);
        if ($section === null || $section['campus_id'] !== $campusId || $section['academic_session_id'] !== $academicSessionId) {
            throw new InvalidArgumentException("Section [{$sectionId}] does not match campus [{$campusId}] and session [{$academicSessionId}].");
        }

        /** @var StaffMember $staff */
        $staff = StaffMember::query()->findOrFail($staffMemberId);

        return DB::connection('tenant')->transaction(function () use (
            $campusId,
            $academicSessionId,
            $staff,
            $sectionId,
            $subjectId,
            $isClassTeacher,
            $actorUserId,
            $actorRole,
        ): StaffSubjectAllocation {
            if ($isClassTeacher) {
                StaffSubjectAllocation::query()
                    ->where('academic_session_id', $academicSessionId)
                    ->where('section_id', $sectionId)
                    ->update(['is_class_teacher' => false]);
            }

            /** @var StaffSubjectAllocation $allocation */
            $allocation = StaffSubjectAllocation::query()->updateOrCreate(
                [
                    'academic_session_id' => $academicSessionId,
                    'staff_member_id' => $staff->id,
                    'section_id' => $sectionId,
                    'subject_id' => $subjectId,
                ],
                [
                    'campus_id' => $campusId,
                    'is_class_teacher' => $isClassTeacher,
                ],
            );

            if ($isClassTeacher) {
                $this->sectionService->assignClassTeacher($sectionId, (int) $staff->id);
            }

            if ($actorUserId !== null) {
                $this->auditChainService->recordTenantAudit(
                    eventType: 'staff_subject_allocated',
                    payload: [
                        'staff_member_id' => (int) $staff->id,
                        'section_id' => $sectionId,
                        'subject_id' => $subjectId,
                        'is_class_teacher' => $isClassTeacher,
                    ],
                    actorUserId: $actorUserId,
                    actorRole: $actorRole,
                    campusId: $campusId,
                    auditableType: StaffSubjectAllocation::class,
                    auditableId: (int) $allocation->id,
                );
            }

            event(new StaffAllocationUpdated(
                staffMemberId: (int) $staff->id,
                sectionId: $sectionId,
                isClassTeacher: $isClassTeacher,
            ));

            return $allocation->refresh();
        });
    }
}
