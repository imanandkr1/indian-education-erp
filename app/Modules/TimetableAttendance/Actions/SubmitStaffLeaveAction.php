<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Actions;

use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Platform\Services\CampusQueryService;
use App\Modules\Staff\Services\StaffQueryService;
use App\Modules\TimetableAttendance\Models\Tenant\StaffLeaveRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Submits a StaffLeaveRequest enforcing active staff/campus checks and valid date ordering.
 */
class SubmitStaffLeaveAction
{
    public function __construct(
        private readonly CampusQueryService $campusQueryService,
        private readonly StaffQueryService $staffQueryService,
        private readonly AuditChainService $auditChainService,
    ) {}

    public function execute(
        int $staffMemberId,
        string $leaveType,
        string $startsOn,
        string $endsOn,
        ?string $reason,
        int $requestedByUserId,
        ?string $actorRole = null,
    ): StaffLeaveRequest {
        $staff = $this->staffQueryService->findSummary($staffMemberId);
        if ($staff === null || $staff['status'] !== 'active') {
            throw new InvalidArgumentException("StaffMember [{$staffMemberId}] is inactive or does not exist.");
        }

        $campusId = $staff['primary_campus_id'];
        if (!$this->campusQueryService->isActiveCampus($campusId)) {
            throw new InvalidArgumentException("Campus [{$campusId}] is inactive.");
        }

        $start = CarbonImmutable::parse($startsOn)->toDateString();
        $end = CarbonImmutable::parse($endsOn)->toDateString();

        if ($end < $start) {
            throw new InvalidArgumentException("Leave end date [{$end}] cannot precede start date [{$start}].");
        }

        $trimmedType = strtolower(trim($leaveType));
        if ($trimmedType === '') {
            throw new InvalidArgumentException('Leave type is required.');
        }

        return DB::connection('tenant')->transaction(function () use (
            $campusId,
            $staffMemberId,
            $trimmedType,
            $start,
            $end,
            $reason,
            $requestedByUserId,
            $actorRole,
        ): StaffLeaveRequest {
            $overlapping = StaffLeaveRequest::query()
                ->where('staff_member_id', $staffMemberId)
                ->whereIn('status', ['pending', 'approved'])
                ->whereDate('starts_on', '<=', $end)
                ->whereDate('ends_on', '>=', $start)
                ->exists();

            if ($overlapping) {
                throw new InvalidArgumentException(
                    "StaffMember [{$staffMemberId}] already has a pending or approved leave overlapping {$start} to {$end}."
                );
            }

            /** @var StaffLeaveRequest $leave */
            $leave = StaffLeaveRequest::query()->create([
                'campus_id' => $campusId,
                'staff_member_id' => $staffMemberId,
                'leave_type' => $trimmedType,
                'starts_on' => $start,
                'ends_on' => $end,
                'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
                'status' => 'pending',
                'requested_by_user_id' => $requestedByUserId,
            ]);

            $this->auditChainService->recordTenantAudit(
                eventType: 'staff_leave_submitted',
                payload: [
                    'staff_leave_request_id' => (int) $leave->id,
                    'staff_member_id' => $staffMemberId,
                    'leave_type' => $trimmedType,
                    'starts_on' => $start,
                    'ends_on' => $end,
                ],
                actorUserId: $requestedByUserId,
                actorRole: $actorRole,
                campusId: $campusId,
                auditableType: StaffLeaveRequest::class,
                auditableId: (int) $leave->id,
            );

            return $leave;
        });
    }
}
