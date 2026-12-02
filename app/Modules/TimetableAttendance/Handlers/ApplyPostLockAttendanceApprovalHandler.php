<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Handlers;

use App\Modules\IAM\Contracts\ApprovalActionHandler;
use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\TimetableAttendance\Events\StudentMarkedAbsent;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceRecord;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;

/**
 * Executed atomically inside ApprovalService::approve() (Checker != Maker)
 * to apply a verified post-cutoff or period-locked attendance correction.
 */
class ApplyPostLockAttendanceApprovalHandler implements ApprovalActionHandler
{
    public function __construct(
        private readonly AuditChainService $auditChainService,
    ) {}

    public function handleApproved(ApprovalRequest $approvalRequest, User $checker): void
    {
        /** @var array<string, mixed> $payload */
        $payload = $approvalRequest->payload_json;

        $sessionId = (int) ($payload['attendance_session_id'] ?? $approvalRequest->approvable_id);
        $enrollmentId = (int) $payload['student_enrollment_id'];
        $oldStatus = (string) ($payload['old_status'] ?? 'unmarked');
        $proposedStatus = (string) $payload['proposed_status'];
        $remarks = isset($payload['remarks']) ? (string) $payload['remarks'] : null;

        /** @var AttendanceSession $session */
        $session = AttendanceSession::query()->whereKey($sessionId)->lockForUpdate()->firstOrFail();

        /** @var AttendanceRecord $record */
        $record = AttendanceRecord::query()->updateOrCreate(
            [
                'attendance_session_id' => $session->id,
                'student_enrollment_id' => $enrollmentId,
            ],
            [
                'status' => $proposedStatus,
                'remarks' => $remarks ?? "Approved override (#{$approvalRequest->id})",
            ],
        );

        if ($proposedStatus === 'absent' && $oldStatus !== 'absent') {
            event(new StudentMarkedAbsent(
                campusId: (int) $session->campus_id,
                sectionId: (int) $session->section_id,
                attendanceSessionId: (int) $session->id,
                studentEnrollmentId: $enrollmentId,
                attendanceDate: $session->attendance_date->toDateString(),
                attendanceMode: $session->attendance_mode,
            ));
        }

        $this->auditChainService->recordTenantAudit(
            eventType: 'attendance_post_lock_override_applied',
            payload: [
                'approval_request_id' => (int) $approvalRequest->id,
                'attendance_session_id' => (int) $session->id,
                'attendance_record_id' => (int) $record->id,
                'student_enrollment_id' => $enrollmentId,
                'old_status' => $oldStatus,
                'new_status' => $proposedStatus,
                'maker_user_id' => (int) $approvalRequest->maker_user_id,
                'checker_user_id' => (int) $checker->id,
            ],
            actorUserId: (int) $checker->id,
            actorRole: $checker->getRoleNames()->first(),
            campusId: (int) $session->campus_id,
            auditableType: AttendanceRecord::class,
            auditableId: (int) $record->id,
        );
    }
}
