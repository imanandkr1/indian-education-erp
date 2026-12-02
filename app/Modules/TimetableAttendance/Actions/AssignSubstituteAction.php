<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Actions;

use App\Modules\IAM\Services\AuditChainService;
use App\Modules\TimetableAttendance\Events\SubstitutionAssigned;
use App\Modules\TimetableAttendance\Exceptions\SubstitutionConflictException;
use App\Modules\TimetableAttendance\Models\Tenant\SubstitutionAssignment;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;
use App\Modules\TimetableAttendance\Services\SubstituteAllocatorService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * Atomically assigns or cancels a Substitute teacher after verifying Safeguard #1 & #2
 * (date/day-of-week parity, session bounds, teacher availability, workload caps, active slot uniqueness).
 */
class AssignSubstituteAction
{
    public function __construct(
        private readonly SubstituteAllocatorService $allocatorService,
        private readonly AuditChainService $auditChainService,
    ) {}

    public function execute(
        TimetableSlot $slot,
        string $substitutionDate,
        int $substituteStaffId,
        int $actorUserId,
        ?string $actorRole = null,
    ): SubstitutionAssignment {
        $normalizedDate = CarbonImmutable::parse($substitutionDate)->toDateString();

        $tenantKey = tenancy()->initialized ? (string) tenant('id') : 'default';
        $lockName = substr('ierp_sub_'.hash('sha256', "{$tenantKey}|{$slot->id}|{$normalizedDate}"), 0, 60);
        $conn = DB::connection('tenant');
        $lockRow = $conn->selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lockName]);
        if ((int) ($lockRow->acquired ?? 0) !== 1) {
            throw new RuntimeException('Could not acquire substitution assignment lock.');
        }

        try {
            return $conn->transaction(function () use (
                $slot,
                $normalizedDate,
                $substituteStaffId,
                $actorUserId,
                $actorRole,
            ): SubstitutionAssignment {
                $activeExists = SubstitutionAssignment::query()
                    ->where('timetable_slot_id', $slot->id)
                    ->whereDate('substitution_date', $normalizedDate)
                    ->whereIn('status', ['assigned', 'completed'])
                    ->lockForUpdate()
                    ->exists();

                if ($activeExists) {
                    throw new SubstitutionConflictException(
                        "TimetableSlot [{$slot->id}] on [{$normalizedDate}] already has an active substitute assignment."
                    );
                }

                $ranked = $this->allocatorService->rankCandidates($slot, $normalizedDate);
                $matched = null;
                foreach ($ranked as $candidate) {
                    if ($candidate['staff_member_id'] === $substituteStaffId) {
                        $matched = $candidate;
                        break;
                    }
                }

                if ($matched === null) {
                    throw new SubstitutionConflictException(
                        "StaffMember [{$substituteStaffId}] is ineligible for TimetableSlot [{$slot->id}] on [{$normalizedDate}] (on leave, overlapping slot, wrong campus, or workload cap reached)."
                    );
                }

                /** @var SubstitutionAssignment $assignment */
                $assignment = SubstitutionAssignment::query()->create([
                    'campus_id' => (int) $slot->campus_id,
                    'timetable_slot_id' => (int) $slot->id,
                    'substitution_date' => $normalizedDate,
                    'original_staff_id' => (int) $slot->staff_member_id,
                    'substitute_staff_id' => $substituteStaffId,
                    'assigned_by_user_id' => $actorUserId,
                    'score_snapshot_json' => $matched,
                    'status' => 'assigned',
                ]);

                event(new SubstitutionAssigned(
                    substitutionAssignmentId: (int) $assignment->id,
                    campusId: (int) $slot->campus_id,
                    timetableSlotId: (int) $slot->id,
                    substitutionDate: $normalizedDate,
                    originalStaffId: (int) $slot->staff_member_id,
                    substituteStaffId: $substituteStaffId,
                ));

                $this->auditChainService->recordTenantAudit(
                    eventType: 'substitution_assigned',
                    payload: [
                        'substitution_assignment_id' => (int) $assignment->id,
                        'timetable_slot_id' => (int) $slot->id,
                        'substitution_date' => $normalizedDate,
                        'original_staff_id' => (int) $slot->staff_member_id,
                        'substitute_staff_id' => $substituteStaffId,
                        'score' => $matched['score'],
                    ],
                    actorUserId: $actorUserId,
                    actorRole: $actorRole,
                    campusId: (int) $slot->campus_id,
                    auditableType: SubstitutionAssignment::class,
                    auditableId: (int) $assignment->id,
                );

                return $assignment;
            });
        } finally {
            $conn->selectOne('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    public function cancel(
        SubstitutionAssignment $assignment,
        int $actorUserId,
        ?string $actorRole = null,
        string $reason = 'Cancelled by coordinator',
    ): SubstitutionAssignment {
        return DB::connection('tenant')->transaction(function () use ($assignment, $actorUserId, $actorRole, $reason): SubstitutionAssignment {
            /** @var SubstitutionAssignment $locked */
            $locked = SubstitutionAssignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'cancelled') {
                throw new LogicException("SubstitutionAssignment [{$locked->id}] is already cancelled.");
            }

            $locked->update(['status' => 'cancelled']);

            $this->auditChainService->recordTenantAudit(
                eventType: 'substitution_cancelled',
                payload: [
                    'substitution_assignment_id' => (int) $locked->id,
                    'timetable_slot_id' => (int) $locked->timetable_slot_id,
                    'substitution_date' => $locked->substitution_date->toDateString(),
                    'reason' => trim($reason),
                ],
                actorUserId: $actorUserId,
                actorRole: $actorRole,
                campusId: (int) $locked->campus_id,
                auditableType: SubstitutionAssignment::class,
                auditableId: (int) $locked->id,
            );

            return $locked->refresh();
        });
    }
}
