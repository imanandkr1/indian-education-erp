<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Services\StudentQueryService;
use App\Modules\TimetableAttendance\Services\AttendanceQueryService;
use App\Support\Tenancy\ActiveCampusContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TimetableController extends Controller
{
    public function __construct(
        private readonly AcademicLookupService $academicLookupService,
        private readonly AttendanceQueryService $attendanceQueryService,
        private readonly StudentQueryService $studentQueryService,
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function mySchedule(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$user->hasPermissionTo('timetable.view')) {
            return response()->json([
                'status' => 'error',
                'code' => 'FORBIDDEN',
                'message' => 'You do not have permission to view timetables.',
            ], 403);
        }

        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'academic_session_id' => ['nullable', 'integer'],
        ]);

        $sessionId = isset($validated['academic_session_id'])
            ? (int) $validated['academic_session_id']
            : $this->academicLookupService->activeSessionId();

        if ($sessionId === null) {
            return response()->json([
                'status' => 'ok',
                'data' => ['staff_member_id' => null, 'slots' => [], 'substitutions' => []],
            ]);
        }

        $forDate = isset($validated['date'])
            ? (string) $validated['date']
            : CarbonImmutable::today()->toDateString();

        return response()->json([
            'status' => 'ok',
            'data' => $this->attendanceQueryService->teacherSchedule((int) $user->id, $sessionId, $forDate),
        ]);
    }

    public function childSchedule(Request $request, int $student_id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$user->hasPermissionTo('timetable.view')) {
            return response()->json([
                'status' => 'error',
                'code' => 'FORBIDDEN',
                'message' => 'You do not have permission to view student timetables.',
            ], 403);
        }

        if (!$this->canAccessStudentRecord($user, $student_id)) {
            return response()->json([
                'status' => 'error',
                'code' => 'STUDENT_ACCESS_DENIED',
                'message' => 'You are not authorized to view this student timetable.',
            ], 403);
        }

        return response()->json([
            'status' => 'ok',
            'data' => $this->attendanceQueryService->studentTimetableSummary($student_id),
        ]);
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
