<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Services\StudentQueryService;
use App\Modules\TimetableAttendance\Actions\RequestPostLockAttendanceEditAction;
use App\Modules\TimetableAttendance\Actions\SyncOfflineAttendanceAction;
use App\Modules\TimetableAttendance\Exceptions\OfflineSyncConflictException;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use App\Modules\TimetableAttendance\Services\AttendanceQueryService;
use App\Support\Tenancy\ActiveCampusContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class OfflineAttendanceController extends Controller
{
    public function __construct(
        private readonly AcademicLookupService $academicLookupService,
        private readonly AttendanceQueryService $attendanceQueryService,
        private readonly StudentQueryService $studentQueryService,
        private readonly SyncOfflineAttendanceAction $syncOfflineAttendanceAction,
        private readonly RequestPostLockAttendanceEditAction $postLockRequestAction,
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function offlineRoster(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$user->hasPermissionTo('attendance.mark')) {
            return response()->json([
                'status' => 'error',
                'code' => 'FORBIDDEN',
                'message' => 'You do not have permission to fetch offline attendance rosters.',
            ], 403);
        }

        $validated = $request->validate([
            'campus_id' => ['nullable', 'integer'],
            'section_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $requestedCampusId = isset($validated['campus_id']) ? (int) $validated['campus_id'] : null;
        if ($requestedCampusId !== null && !$this->campusContext->userCanAccessCampus($requestedCampusId, $user)) {
            return response()->json([
                'status' => 'error',
                'code' => 'CAMPUS_ACCESS_DENIED',
                'message' => 'Access denied for the requested campus.',
            ], 403);
        }

        $campusId = $requestedCampusId ?? $this->campusContext->getActiveCampusId($user);
        $sessionId = $this->academicLookupService->activeSessionId();
        $forDate = isset($validated['date']) ? (string) $validated['date'] : CarbonImmutable::today()->toDateString();

        if ($campusId === null || $sessionId === null) {
            return response()->json([
                'status' => 'ok',
                'data' => [
                    'academic_session_id' => $sessionId,
                    'campus_id' => $campusId,
                    'date' => $forDate,
                    'sections' => [],
                ],
            ]);
        }

        $requestedSectionId = isset($validated['section_id']) ? (int) $validated['section_id'] : null;
        $restrictToTeacher = $this->isTeacherOnlyScope($user);

        if ($restrictToTeacher) {
            $scope = $this->attendanceQueryService->teacherAssignedScope((int) $user->id, $sessionId, $forDate);

            if ($requestedSectionId !== null && !in_array($requestedSectionId, $scope['section_ids'], true)) {
                return response()->json([
                    'status' => 'error',
                    'code' => 'TEACHER_SECTION_UNAUTHORIZED',
                    'message' => 'You are not assigned to the requested section.',
                ], 403);
            }

            $allowedSectionIds = $requestedSectionId !== null
                ? [$requestedSectionId]
                : $scope['section_ids'];

            $sections = $allowedSectionIds === []
                ? []
                : $this->attendanceQueryService->minimalOfflineRoster($campusId, $sessionId, $allowedSectionIds);
        } else {
            if ($requestedSectionId !== null) {
                $secSummary = $this->academicLookupService->findSectionWithUnit($requestedSectionId);
                if ($secSummary === null || $secSummary['campus_id'] !== $campusId) {
                    return response()->json([
                        'status' => 'error',
                        'code' => 'SECTION_ACCESS_DENIED',
                        'message' => 'Requested section does not belong to the active campus.',
                    ], 403);
                }

                $sections = $this->attendanceQueryService->minimalOfflineRoster($campusId, $sessionId, [$requestedSectionId]);
            } else {
                $sections = $this->attendanceQueryService->minimalOfflineRoster($campusId, $sessionId, []);
            }
        }

        return response()->json([
            'status' => 'ok',
            'data' => [
                'academic_session_id' => $sessionId,
                'campus_id' => $campusId,
                'date' => $forDate,
                'sections' => $sections,
            ],
        ]);
    }

    public function offlineSync(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$user->hasPermissionTo('attendance.mark')) {
            return response()->json([
                'status' => 'error',
                'code' => 'FORBIDDEN',
                'message' => 'You do not have permission to sync student attendance.',
            ], 403);
        }

        $validated = $request->validate([
            'client_sync_id' => ['required', 'uuid'],
            'campus_id' => ['required', 'integer'],
            'batches' => ['required', 'array', 'min:1', 'max:50'],
            'batches.*.local_batch_key' => ['required', 'string', 'max:120'],
            'batches.*.section_id' => ['required', 'integer'],
            'batches.*.attendance_date' => ['required', 'date_format:Y-m-d'],
            'batches.*.attendance_mode' => ['required', 'in:daily,period'],
            'batches.*.timetable_slot_id' => ['nullable', 'integer'],
            'batches.*.records' => ['required', 'array', 'min:1', 'max:250'],
            'batches.*.records.*.student_enrollment_id' => ['required', 'integer'],
            'batches.*.records.*.status' => ['required', 'in:present,absent,late,half_day,excused'],
            'batches.*.records.*.remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $campusId = (int) $validated['campus_id'];
        if (!$this->campusContext->userCanAccessCampus($campusId, $user)) {
            return response()->json([
                'status' => 'error',
                'code' => 'CAMPUS_ACCESS_DENIED',
                'message' => 'Access denied for the requested campus.',
            ], 403);
        }

        try {
            $result = $this->syncOfflineAttendanceAction->execute(
                clientSyncId: (string) $validated['client_sync_id'],
                campusId: $campusId,
                batches: $validated['batches'],
                actorUserId: (int) $user->id,
                actorRole: $user->getRoleNames()->first(),
                restrictToAssignedScope: $this->isTeacherOnlyScope($user),
            );

            return response()->json([
                'status' => 'ok',
                'data' => $result,
            ]);
        } catch (OfflineSyncConflictException $e) {
            $httpCode = $e->reasonCode === 'DUPLICATE_UUID_PAYLOAD_MISMATCH' ? 409 : 403;

            return response()->json([
                'status' => 'error',
                'code' => $e->reasonCode,
                'message' => $e->getMessage(),
            ], $httpCode);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'VALIDATION_ERROR',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function submitPostLockRequest(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$user->hasAnyPermission(['attendance.mark', 'attendance.approve'])) {
            return response()->json([
                'status' => 'error',
                'code' => 'FORBIDDEN',
                'message' => 'You do not have permission to request attendance corrections.',
            ], 403);
        }

        $validated = $request->validate([
            'attendance_session_id' => ['required', 'integer'],
            'student_enrollment_id' => ['required', 'integer'],
            'proposed_status' => ['required', 'in:present,absent,late,half_day,excused'],
            'maker_reason' => ['required', 'string', 'max:500'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var AttendanceSession|null $session */
        $session = AttendanceSession::query()->find((int) $validated['attendance_session_id']);
        if ($session === null) {
            return response()->json([
                'status' => 'error',
                'code' => 'NOT_FOUND',
                'message' => 'AttendanceSession not found.',
            ], 404);
        }

        if (!$this->campusContext->userCanAccessCampus((int) $session->campus_id, $user)) {
            return response()->json([
                'status' => 'error',
                'code' => 'CAMPUS_ACCESS_DENIED',
                'message' => 'Access denied for this campus attendance session.',
            ], 403);
        }

        if ($this->isTeacherOnlyScope($user)) {
            $scope = $this->attendanceQueryService->teacherAssignedScope(
                userId: (int) $user->id,
                sessionId: (int) $session->academic_session_id,
                forDate: $session->attendance_date->toDateString(),
            );

            if (!in_array((int) $session->section_id, $scope['section_ids'], true)) {
                return response()->json([
                    'status' => 'error',
                    'code' => 'TEACHER_SECTION_UNAUTHORIZED',
                    'message' => 'You are not assigned to this section.',
                ], 403);
            }
        }

        try {
            $approvalId = $this->postLockRequestAction->execute(
                attendanceSession: $session,
                studentEnrollmentId: (int) $validated['student_enrollment_id'],
                proposedStatus: (string) $validated['proposed_status'],
                makerReason: (string) $validated['maker_reason'],
                makerUserId: (int) $user->id,
                remarks: isset($validated['remarks']) ? (string) $validated['remarks'] : null,
            );

            return response()->json([
                'status' => 'ok',
                'data' => ['approval_request_id' => $approvalId],
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'VALIDATION_ERROR',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function childAttendance(Request $request, int $student_id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$user->hasPermissionTo('attendance.view')) {
            return response()->json([
                'status' => 'error',
                'code' => 'FORBIDDEN',
                'message' => 'You do not have permission to view student attendance.',
            ], 403);
        }

        if (!$this->canAccessStudentRecord($user, $student_id)) {
            return response()->json([
                'status' => 'error',
                'code' => 'STUDENT_ACCESS_DENIED',
                'message' => 'You are not authorized to view this student attendance.',
            ], 403);
        }

        return response()->json([
            'status' => 'ok',
            'data' => $this->attendanceQueryService->studentAttendanceSummary($student_id),
        ]);
    }

    private function isTeacherOnlyScope(User $user): bool
    {
        return !$user->hasAnyRole(['organisation_admin', 'school_admin', 'principal', 'academic_coordinator']);
    }

    private function canAccessStudentRecord(User $user, int $studentId): bool
    {
        if ($this->studentQueryService->guardianOwnsStudent((int) $user->id, $studentId)) {
            return true;
        }

        $ownStudentId = $this->studentQueryService->findStudentIdForUser((int) $user->id);
        if ($ownStudentId !== null && $ownStudentId === $studentId) {
            return true;
        }

        if ($user->hasAnyRole(['organisation_admin', 'school_admin', 'principal', 'academic_coordinator'])) {
            $enr = $this->studentQueryService->activeEnrollmentForStudent($studentId);
            if ($enr !== null) {
                return $this->campusContext->userCanAccessCampus($enr['campus_id'], $user);
            }
        }

        return false;
    }
}
