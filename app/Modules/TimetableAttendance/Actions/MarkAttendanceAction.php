<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Actions;

use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Services\AcademicLockService;
use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Platform\Services\CampusQueryService;
use App\Modules\Staff\Services\StaffQueryService;
use App\Modules\Student\Services\StudentQueryService;
use App\Modules\TimetableAttendance\Events\StudentMarkedAbsent;
use App\Modules\TimetableAttendance\Exceptions\AttendanceSessionLockedException;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceRecord;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use App\Modules\TimetableAttendance\Models\Tenant\StaffAttendanceRecord;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Transactional Daily & Period Student Attendance marking + Finalization + Staff Attendance marking.
 *
 * Enforces:
 *  - Stage 6 AcademicLockService (`attendance` & `session_all`)
 *  - Safeguard #2 (period slot dayOfWeekIso parity, section match, session date bounds)
 *  - Finalized/locked AttendanceSession protection (Server-Wins)
 */
class MarkAttendanceAction
{
    /**
     * @var list<string>
     */
    public const VALID_STUDENT_STATUSES = ['present', 'absent', 'late', 'half_day', 'excused'];

    /**
     * @var list<string>
     */
    public const VALID_STAFF_STATUSES = ['present', 'absent', 'half_day', 'on_leave'];

    public function __construct(
        private readonly CampusQueryService $campusQueryService,
        private readonly AcademicLookupService $academicLookupService,
        private readonly AcademicLockService $lockService,
        private readonly StudentQueryService $studentQueryService,
        private readonly StaffQueryService $staffQueryService,
        private readonly AuditChainService $auditChainService,
    ) {}

    /**
     * @param  list<array{student_enrollment_id: int, status: string, remarks?: string|null}>  $records
     *
     * @throws PeriodLockedException|AttendanceSessionLockedException|InvalidArgumentException
     */
    public function markStudentRegister(
        int $campusId,
        int $sectionId,
        string $attendanceDate,
        string $attendanceMode,
        ?int $timetableSlotId,
        array $records,
        int $actorUserId,
        ?string $actorRole = null,
        bool $finalizeImmediately = false,
    ): AttendanceSession {
        if (!$this->campusQueryService->isActiveCampus($campusId)) {
            throw new InvalidArgumentException("Target campus [{$campusId}] is inactive or invalid.");
        }

        if (!in_array($attendanceMode, ['daily', 'period'], true)) {
            throw new InvalidArgumentException("Unsupported attendance_mode [{$attendanceMode}].");
        }

        if ($attendanceMode === 'daily' && $timetableSlotId !== null) {
            throw new InvalidArgumentException('Daily attendance mode must not carry a timetable_slot_id.');
        }

        if ($attendanceMode === 'period' && $timetableSlotId === null) {
            throw new InvalidArgumentException('Period attendance mode requires a timetable_slot_id.');
        }

        $section = $this->academicLookupService->findSectionWithUnit($sectionId);
        if ($section === null || $section['campus_id'] !== $campusId) {
            throw new InvalidArgumentException("Section [{$sectionId}] does not belong to active campus [{$campusId}].");
        }

        $sessionId = $section['academic_session_id'];
        $academicSession = $this->academicLookupService->findSessionSummary($sessionId);
        $dateObj = CarbonImmutable::parse($attendanceDate)->startOfDay();
        $normalizedDate = $dateObj->toDateString();

        if ($academicSession === null || $normalizedDate < $academicSession['starts_on'] || $normalizedDate > $academicSession['ends_on']) {
            throw new InvalidArgumentException(
                "Attendance date [{$normalizedDate}] falls outside AcademicSession [{$sessionId}] bounds."
            );
        }

        if ($timetableSlotId !== null) {
            /** @var TimetableSlot|null $slot */
            $slot = TimetableSlot::query()->find($timetableSlotId);
            if ($slot === null || (int) $slot->section_id !== $sectionId || (int) $slot->academic_session_id !== $sessionId) {
                throw new InvalidArgumentException("TimetableSlot [{$timetableSlotId}] does not match section [{$sectionId}] and session [{$sessionId}].");
            }

            if ($dateObj->dayOfWeekIso !== (int) $slot->day_of_week) {
                throw new InvalidArgumentException(
                    "Attendance date [{$normalizedDate}] (ISO day {$dateObj->dayOfWeekIso}) does not match TimetableSlot day_of_week [{$slot->day_of_week}]."
                );
            }
        }

        $this->lockService->assertPeriodUnlocked($sessionId, 'attendance', $campusId);

        if ($records === []) {
            throw new InvalidArgumentException('At least one attendance record is required.');
        }

        $validEnrollments = array_flip($this->studentQueryService->validActiveEnrollmentIdsForSection($sectionId, $sessionId));
        foreach ($records as $item) {
            $enrollmentId = (int) $item['student_enrollment_id'];
            if (!isset($validEnrollments[$enrollmentId])) {
                throw new InvalidArgumentException(
                    "StudentEnrollment [{$enrollmentId}] does not belong actively to section [{$sectionId}] in session [{$sessionId}]."
                );
            }

            if (!in_array((string) $item['status'], self::VALID_STUDENT_STATUSES, true)) {
                throw new InvalidArgumentException("Invalid attendance status [{$item['status']}].");
            }
        }

        return DB::connection('tenant')->transaction(function () use (
            $campusId,
            $sessionId,
            $sectionId,
            $timetableSlotId,
            $attendanceMode,
            $normalizedDate,
            $records,
            $actorUserId,
            $actorRole,
            $finalizeImmediately,
        ): AttendanceSession {
            $slotScopeId = $timetableSlotId ?? 0;

            /** @var AttendanceSession|null $session */
            $session = AttendanceSession::query()
                ->where('section_id', $sectionId)
                ->whereDate('attendance_date', $normalizedDate)
                ->where('attendance_mode', $attendanceMode)
                ->where('slot_scope_id', $slotScopeId)
                ->lockForUpdate()
                ->first();

            if ($session !== null && ($session->is_finalized || $session->is_locked)) {
                throw new AttendanceSessionLockedException(
                    "AttendanceSession [{$session->id}] for section [{$sectionId}] on [{$normalizedDate}] is already finalized/locked; Maker-Checker correction is required."
                );
            }

            if ($session === null) {
                /** @var AttendanceSession $session */
                $session = AttendanceSession::query()->create([
                    'campus_id' => $campusId,
                    'academic_session_id' => $sessionId,
                    'section_id' => $sectionId,
                    'timetable_slot_id' => $timetableSlotId,
                    'attendance_mode' => $attendanceMode,
                    'attendance_date' => $normalizedDate,
                    'taken_by_user_id' => $actorUserId,
                    'is_finalized' => $finalizeImmediately,
                    'finalized_at' => $finalizeImmediately ? now() : null,
                    'finalized_by_user_id' => $finalizeImmediately ? $actorUserId : null,
                    'is_locked' => false,
                ]);
            } elseif ($finalizeImmediately) {
                $session->update([
                    'is_finalized' => true,
                    'finalized_at' => now(),
                    'finalized_by_user_id' => $actorUserId,
                ]);
            }

            $absentees = [];
            foreach ($records as $item) {
                $enrollmentId = (int) $item['student_enrollment_id'];
                $status = (string) $item['status'];
                $remarks = isset($item['remarks']) && trim((string) $item['remarks']) !== ''
                    ? mb_substr(trim((string) $item['remarks']), 0, 255)
                    : null;

                AttendanceRecord::query()->updateOrCreate(
                    [
                        'attendance_session_id' => $session->id,
                        'student_enrollment_id' => $enrollmentId,
                    ],
                    [
                        'status' => $status,
                        'remarks' => $remarks,
                    ],
                );

                if ($status === 'absent') {
                    $absentees[] = $enrollmentId;
                }
            }

            foreach ($absentees as $absentEnrollmentId) {
                event(new StudentMarkedAbsent(
                    campusId: $campusId,
                    sectionId: $sectionId,
                    attendanceSessionId: (int) $session->id,
                    studentEnrollmentId: $absentEnrollmentId,
                    attendanceDate: $normalizedDate,
                    attendanceMode: $attendanceMode,
                ));
            }

            $this->auditChainService->recordTenantAudit(
                eventType: 'student_attendance_marked',
                payload: [
                    'attendance_session_id' => (int) $session->id,
                    'section_id' => $sectionId,
                    'attendance_mode' => $attendanceMode,
                    'attendance_date' => $normalizedDate,
                    'record_count' => count($records),
                    'finalized' => (bool) $session->is_finalized,
                ],
                actorUserId: $actorUserId,
                actorRole: $actorRole,
                campusId: $campusId,
                auditableType: AttendanceSession::class,
                auditableId: (int) $session->id,
            );

            return $session->refresh();
        });
    }

    public function finalizeSession(
        AttendanceSession $attendanceSession,
        int $actorUserId,
        ?string $actorRole = null,
    ): AttendanceSession {
        $this->lockService->assertPeriodUnlocked(
            (int) $attendanceSession->academic_session_id,
            'attendance',
            (int) $attendanceSession->campus_id,
        );

        return DB::connection('tenant')->transaction(function () use ($attendanceSession, $actorUserId, $actorRole): AttendanceSession {
            /** @var AttendanceSession $locked */
            $locked = AttendanceSession::query()->whereKey($attendanceSession->id)->lockForUpdate()->firstOrFail();

            if (!$locked->is_finalized) {
                $locked->update([
                    'is_finalized' => true,
                    'finalized_at' => now(),
                    'finalized_by_user_id' => $actorUserId,
                ]);

                $this->auditChainService->recordTenantAudit(
                    eventType: 'attendance_session_finalized',
                    payload: [
                        'attendance_session_id' => (int) $locked->id,
                        'section_id' => (int) $locked->section_id,
                        'attendance_date' => $locked->attendance_date->toDateString(),
                    ],
                    actorUserId: $actorUserId,
                    actorRole: $actorRole,
                    campusId: (int) $locked->campus_id,
                    auditableType: AttendanceSession::class,
                    auditableId: (int) $locked->id,
                );
            }

            return $locked->refresh();
        });
    }

    /**
     * Record daily staff attendance (validates active staff & campus membership).
     */
    public function markStaffAttendance(
        int $campusId,
        int $staffMemberId,
        string $attendanceDate,
        string $status,
        ?string $remarks,
        int $actorUserId,
        ?string $actorRole = null,
    ): StaffAttendanceRecord {
        if (!$this->campusQueryService->isActiveCampus($campusId)) {
            throw new InvalidArgumentException("Campus [{$campusId}] is inactive.");
        }

        $staff = $this->staffQueryService->findSummary($staffMemberId);
        if ($staff === null || $staff['primary_campus_id'] !== $campusId) {
            throw new InvalidArgumentException("StaffMember [{$staffMemberId}] does not belong to campus [{$campusId}].");
        }

        if (!in_array($status, self::VALID_STAFF_STATUSES, true)) {
            throw new InvalidArgumentException("Invalid staff attendance status [{$status}].");
        }

        $dateStr = CarbonImmutable::parse($attendanceDate)->toDateString();

        foreach ($this->academicLookupService->sessionIdsContainingDate($dateStr) as $sessionId) {
            $this->lockService->assertPeriodUnlocked($sessionId, 'attendance', $campusId);
        }

        return DB::connection('tenant')->transaction(function () use (
            $campusId,
            $staffMemberId,
            $dateStr,
            $status,
            $remarks,
            $actorUserId,
            $actorRole,
        ): StaffAttendanceRecord {
            /** @var StaffAttendanceRecord $record */
            $record = StaffAttendanceRecord::query()->updateOrCreate(
                [
                    'staff_member_id' => $staffMemberId,
                    'attendance_date' => $dateStr,
                ],
                [
                    'campus_id' => $campusId,
                    'status' => $status,
                    'remarks' => $remarks !== null && trim($remarks) !== '' ? trim($remarks) : null,
                    'marked_by_user_id' => $actorUserId,
                ],
            );

            $this->auditChainService->recordTenantAudit(
                eventType: 'staff_attendance_marked',
                payload: [
                    'staff_attendance_record_id' => (int) $record->id,
                    'staff_member_id' => $staffMemberId,
                    'attendance_date' => $dateStr,
                    'status' => $status,
                ],
                actorUserId: $actorUserId,
                actorRole: $actorRole,
                campusId: $campusId,
                auditableType: StaffAttendanceRecord::class,
                auditableId: (int) $record->id,
            );

            return $record;
        });
    }
}
