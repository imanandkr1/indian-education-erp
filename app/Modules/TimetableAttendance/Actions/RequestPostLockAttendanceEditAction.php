<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Actions;

use App\Modules\IAM\Services\ApprovalService;
use App\Modules\Student\Services\StudentQueryService;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceRecord;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use InvalidArgumentException;

/**
 * Submits a Maker-Checker ApprovalRequest to override a finalized or period-locked
 * student attendance mark while preserving old vs. proposed status evidence.
 */
class RequestPostLockAttendanceEditAction
{
    public const ACTION_TYPE = 'attendance.post_lock_edit';

    public function __construct(
        private readonly ApprovalService $approvalService,
        private readonly StudentQueryService $studentQueryService,
    ) {}

    public function execute(
        AttendanceSession $attendanceSession,
        int $studentEnrollmentId,
        string $proposedStatus,
        string $makerReason,
        int $makerUserId,
        ?string $remarks = null,
    ): int {
        if (!in_array($proposedStatus, MarkAttendanceAction::VALID_STUDENT_STATUSES, true)) {
            throw new InvalidArgumentException("Invalid proposed attendance status [{$proposedStatus}].");
        }

        if (trim($makerReason) === '') {
            throw new InvalidArgumentException('Mandatory justification is required for post-lock attendance edits.');
        }

        $enrollment = $this->studentQueryService->findEnrollmentSummary($studentEnrollmentId);
        if (
            $enrollment === null
            || $enrollment['section_id'] !== (int) $attendanceSession->section_id
            || $enrollment['academic_session_id'] !== (int) $attendanceSession->academic_session_id
        ) {
            throw new InvalidArgumentException("StudentEnrollment [{$studentEnrollmentId}] does not belong to AttendanceSession [{$attendanceSession->id}].");
        }

        /** @var AttendanceRecord|null $existingRecord */
        $existingRecord = AttendanceRecord::query()
            ->where('attendance_session_id', $attendanceSession->id)
            ->where('student_enrollment_id', $studentEnrollmentId)
            ->first();

        $oldStatus = $existingRecord !== null ? $existingRecord->status : 'unmarked';

        return $this->approvalService->submitByUserId(
            makerUserId: $makerUserId,
            approvableType: AttendanceSession::class,
            approvableId: (int) $attendanceSession->id,
            actionType: self::ACTION_TYPE,
            payload: [
                'attendance_session_id' => (int) $attendanceSession->id,
                'student_enrollment_id' => $studentEnrollmentId,
                'old_status' => $oldStatus,
                'proposed_status' => $proposedStatus,
                'remarks' => $remarks !== null && trim($remarks) !== '' ? trim($remarks) : null,
            ],
            makerReason: trim($makerReason),
            campusId: (int) $attendanceSession->campus_id,
        );
    }
}
