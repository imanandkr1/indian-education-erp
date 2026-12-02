<?php

declare(strict_types=1);

namespace App\Modules\Student\Services;

use App\Modules\Academic\Services\AcademicLockService;
use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\Academic\Services\SessionRolloverQueryService;
use App\Modules\Academic\Services\SubjectAllocationService;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Student\Exceptions\InvalidRolloverException;
use App\Modules\Student\Models\Tenant\SessionRolloverBatch;
use App\Modules\Student\Models\Tenant\StudentEnrollment;
use App\Modules\Student\States\ActiveState;
use App\Modules\Student\States\AlumniState;
use App\Modules\Student\States\PromotedState;
use Illuminate\Support\Facades\DB;

/**
 * Evaluates Stage 6 PromotionRules and promotes / detains / graduates cohorts cleanly
 * into the target AcademicSession without overwriting historical enrollment records.
 *
 * Safeguard #4: Fully idempotent / resumable — skips students already enrolled in target_session_id
 * without throwing duplicate key errors or mutating source academic_unit_id/section_id/roll_number.
 */
class SessionRolloverService
{
    public function __construct(
        private readonly AcademicLockService $lockService,
        private readonly AcademicLookupService $academicLookupService,
        private readonly SessionRolloverQueryService $rolloverQueryService,
        private readonly SubjectAllocationService $subjectAllocationService,
        private readonly AuditChainService $auditChainService,
    ) {}

    /**
     * @return array{eligible_total: int, would_promote: int, would_graduate: int, would_skip: int}
     */
    public function preview(int $sourceSessionId, int $targetSessionId, ?int $campusId = null): array
    {
        $this->assertValidSessions($sourceSessionId, $targetSessionId, $campusId);

        $rules = $this->rolloverQueryService->getPromotionRulesMap($sourceSessionId);
        $enrollments = StudentEnrollment::query()
            ->where('academic_session_id', $sourceSessionId)
            ->where('enrollment_status', 'active')
            ->when($campusId !== null, fn ($q) => $q->where('campus_id', $campusId))
            ->get();

        $alreadyInTarget = StudentEnrollment::query()
            ->where('academic_session_id', $targetSessionId)
            ->pluck('student_id')
            ->flip()
            ->all();

        $promote = 0;
        $graduate = 0;
        $skip = 0;

        foreach ($enrollments as $enr) {
            if (isset($alreadyInTarget[(int) $enr->student_id])) {
                $skip++;

                continue;
            }

            $rule = $rules[(int) $enr->academic_unit_id] ?? null;
            if ($rule === null || $rule['is_terminal'] || $rule['to_academic_unit_id'] === null) {
                $graduate++;
            } else {
                $promote++;
            }
        }

        return [
            'eligible_total' => $enrollments->count(),
            'would_promote' => $promote,
            'would_graduate' => $graduate,
            'would_skip' => $skip,
        ];
    }

    /**
     * @param  array<int, string>  $decisionsByStudentId  Optional override: `promote`, `detain`, `alumni`
     */
    public function execute(
        int $sourceSessionId,
        int $targetSessionId,
        int $actorUserId,
        ?string $actorRole = null,
        ?int $campusId = null,
        array $decisionsByStudentId = [],
    ): SessionRolloverBatch {
        $this->assertValidSessions($sourceSessionId, $targetSessionId, $campusId);

        $rules = $this->rolloverQueryService->getPromotionRulesMap($sourceSessionId);
        $targetSession = $this->academicLookupService->findSessionSummary($targetSessionId);
        $enrolledOn = $targetSession['starts_on'] ?? now()->toDateString();

        return DB::connection('tenant')->transaction(function () use (
            $sourceSessionId,
            $targetSessionId,
            $campusId,
            $actorUserId,
            $actorRole,
            $rules,
            $enrolledOn,
            $decisionsByStudentId,
        ): SessionRolloverBatch {
            $promotedCount = 0;
            $detainedCount = 0;
            $alumniCount = 0;

            $enrollments = StudentEnrollment::query()
                ->with('student')
                ->where('academic_session_id', $sourceSessionId)
                ->where('enrollment_status', 'active')
                ->when($campusId !== null, fn ($q) => $q->where('campus_id', $campusId))
                ->orderBy('id')
                ->get();

            foreach ($enrollments as $sourceEnrollment) {
                // Safeguard #4: Skip students who already have a target_session_id enrollment.
                $existsInTarget = StudentEnrollment::query()
                    ->where('student_id', $sourceEnrollment->student_id)
                    ->where('academic_session_id', $targetSessionId)
                    ->exists();

                if ($existsInTarget) {
                    continue;
                }

                $student = $sourceEnrollment->student;
                $unitId = (int) $sourceEnrollment->academic_unit_id;
                $rule = $rules[$unitId] ?? null;

                $override = $decisionsByStudentId[(int) $student->id] ?? null;
                $outcome = $override ?? (($rule === null || $rule['is_terminal'] || $rule['to_academic_unit_id'] === null) ? 'alumni' : 'promote');

                $sourceSection = $this->academicLookupService->findSectionSummary((int) $sourceEnrollment->section_id);
                $preferredSectionName = $sourceSection['name'] ?? null;

                if ($outcome === 'alumni') {
                    $sourceEnrollment->update([
                        'enrollment_status' => 'graduated',
                        'closed_on' => now()->toDateString(),
                    ]);
                    $student->effective_leaving_on = now()->toDateString();
                    $student->lifecycle_state->transitionTo(AlumniState::class);
                    $student->save();
                    $alumniCount++;

                    continue;
                }

                if ($outcome === 'detain') {
                    $targetUnitId = $unitId;
                    $targetSectionId = $this->rolloverQueryService->findTargetSectionId(
                        (int) $sourceEnrollment->campus_id,
                        $targetSessionId,
                        $targetUnitId,
                        $preferredSectionName,
                    );

                    if ($targetSectionId === null) {
                        throw new InvalidRolloverException(
                            "No active section found in target session [{$targetSessionId}] for detained unit [{$targetUnitId}]."
                        );
                    }

                    $targetSectionSummary = $this->academicLookupService->findSectionSummary($targetSectionId);
                    $targetCampusId = $targetSectionSummary['campus_id'] ?? (int) $sourceEnrollment->campus_id;

                    $sourceEnrollment->update([
                        'enrollment_status' => 'detained',
                        'closed_on' => now()->toDateString(),
                    ]);

                    /** @var StudentEnrollment $newEnrollment */
                    $newEnrollment = StudentEnrollment::query()->create([
                        'student_id' => $student->id,
                        'campus_id' => $targetCampusId,
                        'academic_session_id' => $targetSessionId,
                        'academic_unit_id' => $targetUnitId,
                        'section_id' => $targetSectionId,
                        'roll_number' => $sourceEnrollment->roll_number,
                        'enrollment_status' => 'active',
                        'enrolled_on' => $enrolledOn,
                    ]);

                    $this->subjectAllocationService->allocateDefaultForUnit((int) $newEnrollment->id, $targetUnitId);
                    $detainedCount++;

                    continue;
                }

                // Standard promotion -> next academic unit
                if ($rule === null || $rule['to_academic_unit_id'] === null) {
                    throw new InvalidRolloverException(
                        "Cannot promote unit [{$unitId}]: no PromotionRule target unit configured in session [{$sourceSessionId}]."
                    );
                }

                $targetUnitId = $rule['to_academic_unit_id'];
                $targetSectionId = $this->rolloverQueryService->findTargetSectionId(
                    (int) $sourceEnrollment->campus_id,
                    $targetSessionId,
                    $targetUnitId,
                    $preferredSectionName,
                );

                if ($targetSectionId === null) {
                    throw new InvalidRolloverException(
                        "No active section found in target session [{$targetSessionId}] for target unit [{$targetUnitId}]."
                    );
                }

                $targetSectionSummary = $this->academicLookupService->findSectionSummary($targetSectionId);
                $targetCampusId = $targetSectionSummary['campus_id'] ?? (int) $sourceEnrollment->campus_id;

                $sourceEnrollment->update([
                    'enrollment_status' => 'promoted',
                    'closed_on' => now()->toDateString(),
                ]);

                /** @var StudentEnrollment $newEnrollment */
                $newEnrollment = StudentEnrollment::query()->create([
                    'student_id' => $student->id,
                    'campus_id' => $targetCampusId,
                    'academic_session_id' => $targetSessionId,
                    'academic_unit_id' => $targetUnitId,
                    'section_id' => $targetSectionId,
                    'roll_number' => null,
                    'enrollment_status' => 'active',
                    'enrolled_on' => $enrolledOn,
                ]);

                if ((int) $student->primary_campus_id !== $targetCampusId) {
                    $student->update(['primary_campus_id' => $targetCampusId]);
                }

                // Transition Active -> Promoted -> Active for the new academic session
                if ($student->lifecycle_state instanceof ActiveState) {
                    $student->lifecycle_state->transitionTo(PromotedState::class);
                    $student->lifecycle_state->transitionTo(ActiveState::class);
                }

                $this->subjectAllocationService->allocateDefaultForUnit((int) $newEnrollment->id, $targetUnitId);
                $promotedCount++;
            }

            /** @var SessionRolloverBatch $batch */
            $batch = SessionRolloverBatch::query()->create([
                'source_session_id' => $sourceSessionId,
                'target_session_id' => $targetSessionId,
                'campus_id' => $campusId,
                'promoted_count' => $promotedCount,
                'detained_count' => $detainedCount,
                'alumni_count' => $alumniCount,
                'arrears_carried_paisa' => 0,
                'status' => 'completed',
                'executed_by_user_id' => $actorUserId,
                'completed_at' => now(),
            ]);

            $this->auditChainService->recordTenantAudit(
                eventType: 'academic_session_rollover_executed',
                payload: [
                    'session_rollover_batch_id' => (int) $batch->id,
                    'source_session_id' => $sourceSessionId,
                    'target_session_id' => $targetSessionId,
                    'campus_id' => $campusId,
                    'promoted_count' => $promotedCount,
                    'detained_count' => $detainedCount,
                    'alumni_count' => $alumniCount,
                ],
                actorUserId: $actorUserId,
                actorRole: $actorRole,
                campusId: $campusId,
                auditableType: SessionRolloverBatch::class,
                auditableId: (int) $batch->id,
            );

            return $batch;
        });
    }

    private function assertValidSessions(int $sourceSessionId, int $targetSessionId, ?int $campusId): void
    {
        if ($sourceSessionId === $targetSessionId) {
            throw new InvalidRolloverException('Source and target AcademicSessions must be distinct.');
        }

        if ($this->academicLookupService->findSessionSummary($sourceSessionId) === null) {
            throw new InvalidRolloverException("Source AcademicSession [{$sourceSessionId}] does not exist.");
        }

        if ($this->academicLookupService->findSessionSummary($targetSessionId) === null) {
            throw new InvalidRolloverException("Target AcademicSession [{$targetSessionId}] does not exist.");
        }

        $this->lockService->assertPeriodUnlocked($targetSessionId, 'session_all', $campusId);
    }
}
