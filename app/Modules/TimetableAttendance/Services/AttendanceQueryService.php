<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Services;

use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\Staff\Services\StaffQueryService;
use App\Modules\Student\Services\StudentQueryService;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceRecord;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use App\Modules\TimetableAttendance\Models\Tenant\SubstitutionAssignment;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;

/**
 * Read-only query helper for Stage 8 Teacher PWA roster scoping, weekly schedules,
 * child timetable/attendance views, and Safeguard #3 assignment checks.
 */
class AttendanceQueryService
{
    public function __construct(
        private readonly AcademicLookupService $academicLookupService,
        private readonly StaffQueryService $staffQueryService,
        private readonly StudentQueryService $studentQueryService,
    ) {}

    /**
     * Resolve exact section IDs and slot IDs a teacher is actively authorized to access
     * on `forDate` (Class Teacher, TimetableSlot Subject Teacher, or active Substitute).
     *
     * @return array{staff_member_id: int|null, section_ids: list<int>, slot_ids: list<int>}
     */
    public function teacherAssignedScope(int $userId, int $sessionId, string $forDate): array
    {
        $staff = $this->staffQueryService->findByUserId($userId);
        if ($staff === null || $staff['status'] !== 'active') {
            return ['staff_member_id' => null, 'section_ids' => [], 'slot_ids' => []];
        }

        $staffMemberId = $staff['id'];
        $classTeacherSectionIds = $this->academicLookupService->sectionIdsForClassTeacherStaff($staffMemberId, $sessionId);
        $allocatedSectionIds = $this->staffQueryService->sectionsAllocatedToStaff($staffMemberId, $sessionId);

        $regularSlots = TimetableSlot::query()
            ->where('academic_session_id', $sessionId)
            ->where('staff_member_id', $staffMemberId)
            ->get(['id', 'section_id']);

        $regularSectionIds = $regularSlots->pluck('section_id')->map(static fn ($id): int => (int) $id)->all();
        $regularSlotIds = $regularSlots->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $activeSubs = SubstitutionAssignment::query()
            ->with('timetableSlot:id,section_id,academic_session_id')
            ->where('substitute_staff_id', $staffMemberId)
            ->whereDate('substitution_date', $forDate)
            ->whereIn('status', ['assigned', 'completed'])
            ->get();

        $subSectionIds = [];
        $subSlotIds = [];
        foreach ($activeSubs as $sub) {
            if ($sub->timetableSlot !== null && (int) $sub->timetableSlot->academic_session_id === $sessionId) {
                $subSectionIds[] = (int) $sub->timetableSlot->section_id;
                $subSlotIds[] = (int) $sub->timetableSlot->id;
            }
        }

        $sectionIds = array_values(array_unique(array_merge(
            $classTeacherSectionIds,
            $allocatedSectionIds,
            $regularSectionIds,
            $subSectionIds,
        )));

        $slotIds = array_values(array_unique(array_merge(
            $regularSlotIds,
            $subSlotIds,
        )));

        return [
            'staff_member_id' => $staffMemberId,
            'section_ids' => $sectionIds,
            'slot_ids' => $slotIds,
        ];
    }

    /**
     * Build minimal non-PII offline roster payload (`GET /api/v1/attendance/offline-roster`).
     *
     * @param  list<int>  $allowedSectionIds
     * @return list<array{
     *     section_id: int,
     *     campus_id: int,
     *     label: string,
     *     students: list<array{student_enrollment_id: int, student_id: int, roll_number: string|null, full_name: string}>
     * }>
     */
    public function minimalOfflineRoster(int $campusId, int $sessionId, array $allowedSectionIds): array
    {
        $sections = $this->academicLookupService->activeSectionsForCampusAndSession($campusId, $sessionId);

        if ($allowedSectionIds !== []) {
            $allowedSet = array_flip($allowedSectionIds);
            $sections = array_values(array_filter(
                $sections,
                static fn (array $sec): bool => isset($allowedSet[$sec['id']]),
            ));
        }

        $sectionIds = array_map(static fn (array $sec): int => $sec['id'], $sections);
        $groupedStudents = $this->studentQueryService->minimalOfflineRosterBySection($sectionIds, $sessionId);

        $result = [];
        foreach ($sections as $sec) {
            $result[] = [
                'section_id' => $sec['id'],
                'campus_id' => $sec['campus_id'],
                'label' => $sec['label'],
                'students' => $groupedStudents[$sec['id']] ?? [],
            ];
        }

        return $result;
    }

    /**
     * Teacher weekly schedule + date substitutions (`GET /api/v1/timetable/my-schedule`).
     *
     * @return array<string, mixed>
     */
    public function teacherSchedule(int $userId, int $sessionId, string $forDate): array
    {
        $staff = $this->staffQueryService->findByUserId($userId);
        if ($staff === null) {
            return ['staff_member_id' => null, 'slots' => [], 'substitutions' => []];
        }

        $slots = TimetableSlot::query()
            ->with(['section.academicUnit', 'subject:id,code,name'])
            ->where('academic_session_id', $sessionId)
            ->where('staff_member_id', $staff['id'])
            ->orderBy('day_of_week')
            ->orderBy('period_number')
            ->get()
            ->map(static fn (TimetableSlot $slot): array => [
                'id' => (int) $slot->id,
                'campus_id' => (int) $slot->campus_id,
                'section_id' => (int) $slot->section_id,
                'section_label' => trim($slot->section->academicUnit->name.' - '.$slot->section->name),
                'subject_id' => (int) $slot->subject_id,
                'subject_name' => $slot->subject->name,
                'day_of_week' => (int) $slot->day_of_week,
                'period_number' => (int) $slot->period_number,
                'starts_at' => $slot->starts_at,
                'ends_at' => $slot->ends_at,
                'room_code' => $slot->room_code,
            ])
            ->values()
            ->all();

        $substitutions = SubstitutionAssignment::query()
            ->with(['timetableSlot.section.academicUnit', 'timetableSlot.subject:id,name'])
            ->whereDate('substitution_date', $forDate)
            ->whereIn('status', ['assigned', 'completed'])
            ->where(static function ($q) use ($staff): void {
                $q->where('substitute_staff_id', $staff['id'])
                    ->orWhere('original_staff_id', $staff['id']);
            })
            ->get()
            ->map(static fn (SubstitutionAssignment $sub): array => [
                'id' => (int) $sub->id,
                'timetable_slot_id' => (int) $sub->timetable_slot_id,
                'substitution_date' => $sub->substitution_date->toDateString(),
                'role' => (int) $sub->substitute_staff_id === $staff['id'] ? 'cover_teacher' : 'replaced_teacher',
                'section_label' => trim($sub->timetableSlot->section->academicUnit->name.' - '.$sub->timetableSlot->section->name),
                'subject_name' => $sub->timetableSlot->subject->name,
                'period_number' => $sub->timetableSlot !== null ? (int) $sub->timetableSlot->period_number : null,
                'starts_at' => $sub->timetableSlot?->starts_at,
                'ends_at' => $sub->timetableSlot?->ends_at,
            ])
            ->values()
            ->all();

        return [
            'staff_member_id' => $staff['id'],
            'for_date' => $forDate,
            'slots' => $slots,
            'substitutions' => $substitutions,
        ];
    }

    /**
     * Section weekly timetable for a Student / Guardian child view (`GET /api/v1/timetable/child/{student_id}`).
     *
     * @return array<string, mixed>
     */
    public function studentTimetableSummary(int $studentId): array
    {
        $enrollment = $this->studentQueryService->activeEnrollmentForStudent($studentId);
        if ($enrollment === null) {
            return ['student_id' => $studentId, 'slots' => []];
        }

        $slots = TimetableSlot::query()
            ->with(['subject:id,code,name', 'staffMember:id,full_name'])
            ->where('academic_session_id', $enrollment['academic_session_id'])
            ->where('section_id', $enrollment['section_id'])
            ->orderBy('day_of_week')
            ->orderBy('period_number')
            ->get()
            ->map(static fn (TimetableSlot $slot): array => [
                'id' => (int) $slot->id,
                'day_of_week' => (int) $slot->day_of_week,
                'period_number' => (int) $slot->period_number,
                'starts_at' => $slot->starts_at,
                'ends_at' => $slot->ends_at,
                'subject_name' => $slot->subject?->name,
                'teacher_name' => $slot->staffMember?->full_name,
                'room_code' => $slot->room_code,
            ])
            ->values()
            ->all();

        return [
            'student_id' => $studentId,
            'academic_session_id' => $enrollment['academic_session_id'],
            'section_id' => $enrollment['section_id'],
            'slots' => $slots,
        ];
    }

    /**
     * Child/Student attendance register summary & percentage (`DECIMAL(5,2)` scaled integer precision).
     *
     * @return array<string, mixed>
     */
    public function studentAttendanceSummary(int $studentId): array
    {
        $enrollment = $this->studentQueryService->activeEnrollmentForStudent($studentId);
        if ($enrollment === null) {
            return [
                'student_id' => $studentId,
                'total_sessions' => 0,
                'present_equivalent' => 0,
                'attendance_percentage' => '0.00',
                'records' => [],
            ];
        }

        $records = AttendanceRecord::query()
            ->with('session:id,attendance_date,attendance_mode,timetable_slot_id,is_finalized')
            ->where('student_enrollment_id', $enrollment['student_enrollment_id'])
            ->whereHas('session', static fn ($q) => $q->where('attendance_mode', 'daily'))
            ->get()
            ->sortByDesc(static fn (AttendanceRecord $rec): string => $rec->session?->attendance_date?->toDateString() ?? '')
            ->values();

        $total = $records->count();
        $halfPoints = 0; // 2 points = 1 full day, 1 point = half_day (zero PHP float)
        foreach ($records as $rec) {
            if (in_array($rec->status, ['present', 'late', 'excused'], true)) {
                $halfPoints += 2;
            } elseif ($rec->status === 'half_day') {
                $halfPoints += 1;
            }
        }

        $percentage = '0.00';
        if ($total > 0) {
            // (halfPoints / (2 * total)) * 100 in basis points (10000 = 100.00%)
            $bp = intdiv(($halfPoints * 10000) + $total, 2 * $total);
            $percentage = sprintf('%d.%02d', intdiv($bp, 100), $bp % 100);
        }

        return [
            'student_id' => $studentId,
            'academic_session_id' => $enrollment['academic_session_id'],
            'total_sessions' => $total,
            'attendance_percentage' => $percentage,
            'records' => $records->map(static fn (AttendanceRecord $rec): array => [
                'attendance_date' => $rec->session?->attendance_date?->toDateString(),
                'attendance_mode' => $rec->session?->attendance_mode,
                'status' => $rec->status,
                'remarks' => $rec->remarks,
                'is_finalized' => (bool) ($rec->session instanceof AttendanceSession && $rec->session->is_finalized),
            ])->all(),
        ];
    }
}
