<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Actions;

use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Staff\Services\StaffQueryService;
use App\Modules\TimetableAttendance\Events\StaffLeaveApproved;
use App\Modules\TimetableAttendance\Models\Tenant\StaffAttendanceRecord;
use App\Modules\TimetableAttendance\Models\Tenant\StaffLeaveRequest;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Approves or rejects a StaffLeaveRequest (blocking self-approval) and synchronizes
 * `staff_attendance_records` to `on_leave` across all approved leave dates.
 */
class DecideStaffLeaveAction
{
    public function __construct(
        private readonly StaffQueryService $staffQueryService,
        private readonly AuditChainService $auditChainService,
    ) {}

    public function approve(
        StaffLeaveRequest $leaveRequest,
        int $approverUserId,
        ?string $actorRole = null,
        ?string $notes = null,
    ): StaffLeaveRequest {
        return $this->decide($leaveRequest, 'approved', $approverUserId, $actorRole, $notes);
    }

    public function reject(
        StaffLeaveRequest $leaveRequest,
        int $approverUserId,
        ?string $actorRole = null,
        ?string $notes = null,
    ): StaffLeaveRequest {
        return $this->decide($leaveRequest, 'rejected', $approverUserId, $actorRole, $notes);
    }

    private function decide(
        StaffLeaveRequest $leaveRequest,
        string $targetStatus,
        int $approverUserId,
        ?string $actorRole,
        ?string $notes,
    ): StaffLeaveRequest {
        return DB::connection('tenant')->transaction(function () use (
            $leaveRequest,
            $targetStatus,
            $approverUserId,
            $actorRole,
            $notes,
        ): StaffLeaveRequest {
            /** @var StaffLeaveRequest $locked */
            $locked = StaffLeaveRequest::query()->whereKey($leaveRequest->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw new LogicException("StaffLeaveRequest [{$locked->id}] has already been decided [{$locked->status}].");
            }

            if ($locked->requested_by_user_id !== null && (int) $locked->requested_by_user_id === $approverUserId) {
                throw new LogicException('Self-approval of own submitted staff leave request is prohibited.');
            }

            $staffSummary = $this->staffQueryService->findByUserId($approverUserId);
            if ($staffSummary !== null && $staffSummary['id'] === (int) $locked->staff_member_id) {
                throw new InvalidArgumentException('A staff member cannot approve or reject their own leave request.');
            }

            $locked->update([
                'status' => $targetStatus,
                'approved_by_user_id' => $approverUserId,
                'approved_at' => now(),
                'decision_notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            if ($targetStatus === 'approved') {
                foreach (CarbonPeriod::create($locked->starts_on, $locked->ends_on) as $day) {
                    $dateStr = $day->format('Y-m-d');
                    StaffAttendanceRecord::query()->updateOrCreate(
                        [
                            'staff_member_id' => $locked->staff_member_id,
                            'attendance_date' => $dateStr,
                        ],
                        [
                            'campus_id' => $locked->campus_id,
                            'status' => 'on_leave',
                            'remarks' => "Approved leave #{$locked->id} ({$locked->leave_type})",
                            'marked_by_user_id' => $approverUserId,
                        ],
                    );
                }

                event(new StaffLeaveApproved(
                    staffLeaveRequestId: (int) $locked->id,
                    staffMemberId: (int) $locked->staff_member_id,
                    campusId: (int) $locked->campus_id,
                    startsOn: $locked->starts_on->toDateString(),
                    endsOn: $locked->ends_on->toDateString(),
                ));
            }

            $this->auditChainService->recordTenantAudit(
                eventType: $targetStatus === 'approved' ? 'staff_leave_approved' : 'staff_leave_rejected',
                payload: [
                    'staff_leave_request_id' => (int) $locked->id,
                    'staff_member_id' => (int) $locked->staff_member_id,
                    'status' => $targetStatus,
                    'starts_on' => $locked->starts_on->toDateString(),
                    'ends_on' => $locked->ends_on->toDateString(),
                ],
                actorUserId: $approverUserId,
                actorRole: $actorRole,
                campusId: (int) $locked->campus_id,
                auditableType: StaffLeaveRequest::class,
                auditableId: (int) $locked->id,
            );

            return $locked->refresh();
        });
    }
}
