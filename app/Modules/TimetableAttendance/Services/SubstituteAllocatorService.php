<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Services;

use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\Platform\Services\TenantSettingService;
use App\Modules\Staff\Services\StaffQueryService;
use App\Modules\TimetableAttendance\Models\Tenant\StaffAttendanceRecord;
use App\Modules\TimetableAttendance\Models\Tenant\StaffLeaveRequest;
use App\Modules\TimetableAttendance\Models\Tenant\SubstitutionAssignment;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Configurable Substitute Teacher Allocator & Ranking Engine.
 *
 * Safeguard #2: Enforces date day-of-week parity, session bounds, absence/leave exclusion,
 * full time-overlap checks across regular timetable slots and active substitutions,
 * and configurable daily/weekly substitution caps.
 */
class SubstituteAllocatorService
{
    public function __construct(
        private readonly TenantSettingService $tenantSettingService,
        private readonly AcademicLookupService $academicLookupService,
        private readonly StaffQueryService $staffQueryService,
        private readonly TimetableService $timetableService,
    ) {}

    /**
     * @return list<array{
     *     staff_member_id: int,
     *     staff_code: string,
     *     full_name: string,
     *     designation: string,
     *     same_subject: bool,
     *     same_unit: bool,
     *     daily_load: int,
     *     weekly_load: int,
     *     daily_substitutions: int,
     *     weekly_substitutions: int,
     *     score: int
     * }>
     */
    public function rankCandidates(TimetableSlot $slot, string $substitutionDate): array
    {
        $dateObj = CarbonImmutable::parse($substitutionDate)->startOfDay();
        $normalizedDate = $dateObj->toDateString();

        if ($dateObj->dayOfWeekIso !== (int) $slot->day_of_week) {
            throw new InvalidArgumentException(
                "Substitution date [{$normalizedDate}] (ISO day {$dateObj->dayOfWeekIso}) does not match TimetableSlot day_of_week [{$slot->day_of_week}]."
            );
        }

        $session = $this->academicLookupService->findSessionSummary((int) $slot->academic_session_id);
        if ($session === null || $normalizedDate < $session['starts_on'] || $normalizedDate > $session['ends_on']) {
            throw new InvalidArgumentException(
                "Substitution date [{$normalizedDate}] falls outside AcademicSession [{$slot->academic_session_id}] bounds."
            );
        }

        $campusId = (int) $slot->campus_id;
        $sessionId = (int) $slot->academic_session_id;
        $rules = $this->tenantSettingService->substitutionRules($campusId);
        $targetSection = $this->academicLookupService->findSectionWithUnit((int) $slot->section_id);
        $targetUnitId = $targetSection['academic_unit_id'] ?? 0;
        $sectionUnitMap = $this->academicLookupService->sectionUnitMapForSession($sessionId);

        $slotStart = $this->timetableService->normalizeTime($slot->starts_at);
        $slotEnd = $this->timetableService->normalizeTime($slot->ends_at);
        $dayOfWeek = (int) $slot->day_of_week;

        $weekStart = $dateObj->startOfWeek(CarbonImmutable::MONDAY)->toDateString();
        $weekEnd = $dateObj->endOfWeek(CarbonImmutable::SUNDAY)->toDateString();

        // Unavailable staff IDs via approved leave or absent/on_leave attendance on date
        $onLeaveStaffIds = StaffLeaveRequest::query()
            ->where('status', 'approved')
            ->whereDate('starts_on', '<=', $normalizedDate)
            ->whereDate('ends_on', '>=', $normalizedDate)
            ->pluck('staff_member_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $absentStaffIds = StaffAttendanceRecord::query()
            ->whereDate('attendance_date', $normalizedDate)
            ->whereIn('status', ['absent', 'on_leave'])
            ->pluck('staff_member_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $unavailableMap = array_flip(array_merge(
            [(int) $slot->staff_member_id],
            $onLeaveStaffIds,
            $absentStaffIds,
        ));

        // All session timetable slots (for overlap, subject/unit affinity, and weekly load counts)
        $allSessionSlots = TimetableSlot::query()
            ->where('academic_session_id', $sessionId)
            ->get();

        // Active substitutions across the ISO week (for overlap & daily/weekly cap counts)
        $weekSubstitutions = SubstitutionAssignment::query()
            ->with('timetableSlot:id,starts_at,ends_at,day_of_week')
            ->whereDate('substitution_date', '>=', $weekStart)
            ->whereDate('substitution_date', '<=', $weekEnd)
            ->whereIn('status', ['assigned', 'completed'])
            ->get();

        $staffList = $this->staffQueryService->activeTeachingStaffWithAllocationsForCampus($campusId, $sessionId);
        $ranked = [];

        foreach ($staffList as $staff) {
            $staffId = $staff['id'];
            if (isset($unavailableMap[$staffId])) {
                continue;
            }

            $dailyRegularCount = 0;
            $weeklyRegularCount = 0;
            $hasTimeOverlap = false;
            $teachesSubject = in_array((int) $slot->subject_id, $staff['subject_ids'], true);
            $teachesUnit = false;

            foreach ($staff['section_ids'] as $allocSecId) {
                if (($sectionUnitMap[$allocSecId] ?? 0) === $targetUnitId && $targetUnitId > 0) {
                    $teachesUnit = true;
                    break;
                }
            }

            foreach ($allSessionSlots as $s) {
                if ((int) $s->staff_member_id !== $staffId) {
                    continue;
                }

                $weeklyRegularCount++;
                if ((int) $s->subject_id === (int) $slot->subject_id) {
                    $teachesSubject = true;
                }
                if (($sectionUnitMap[(int) $s->section_id] ?? 0) === $targetUnitId && $targetUnitId > 0) {
                    $teachesUnit = true;
                }

                if ((int) $s->day_of_week === $dayOfWeek) {
                    $dailyRegularCount++;
                    $sStart = $this->timetableService->normalizeTime($s->starts_at);
                    $sEnd = $this->timetableService->normalizeTime($s->ends_at);
                    if ($sStart < $slotEnd && $sEnd > $slotStart) {
                        $hasTimeOverlap = true;
                        break;
                    }
                }
            }

            if ($hasTimeOverlap) {
                continue;
            }

            $dailySubsCount = 0;
            $weeklySubsCount = 0;
            foreach ($weekSubstitutions as $sub) {
                if ((int) $sub->substitute_staff_id !== $staffId) {
                    continue;
                }

                $weeklySubsCount++;
                if ($sub->substitution_date->toDateString() === $normalizedDate) {
                    $dailySubsCount++;
                    if ($sub->timetableSlot !== null) {
                        $subStart = $this->timetableService->normalizeTime($sub->timetableSlot->starts_at);
                        $subEnd = $this->timetableService->normalizeTime($sub->timetableSlot->ends_at);
                        if ($subStart < $slotEnd && $subEnd > $slotStart) {
                            $hasTimeOverlap = true;
                            break;
                        }
                    }
                }
            }

            if ($hasTimeOverlap) {
                continue;
            }

            if ($dailySubsCount >= $rules['max_daily_substitutions'] || $weeklySubsCount >= $rules['max_weekly_substitutions']) {
                continue;
            }

            $dailyLoad = $dailyRegularCount + $dailySubsCount;
            $weeklyLoad = $weeklyRegularCount + $weeklySubsCount;

            $score = ($teachesSubject ? $rules['weight_same_subject'] : 0)
                + ($teachesUnit ? $rules['weight_same_unit'] : 0)
                + (max(0, 8 - $dailyLoad) * $rules['weight_low_daily_load'])
                + (max(0, 35 - $weeklyLoad) * $rules['weight_low_weekly_load']);

            $ranked[] = [
                'staff_member_id' => $staffId,
                'staff_code' => $staff['staff_code'],
                'full_name' => $staff['full_name'],
                'designation' => $staff['designation'],
                'same_subject' => $teachesSubject,
                'same_unit' => $teachesUnit,
                'daily_load' => $dailyLoad,
                'weekly_load' => $weeklyLoad,
                'daily_substitutions' => $dailySubsCount,
                'weekly_substitutions' => $weeklySubsCount,
                'score' => $score,
            ];
        }

        usort($ranked, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }
            if ($a['daily_load'] !== $b['daily_load']) {
                return $a['daily_load'] <=> $b['daily_load'];
            }
            if ($a['weekly_load'] !== $b['weekly_load']) {
                return $a['weekly_load'] <=> $b['weekly_load'];
            }

            return strcmp($a['full_name'], $b['full_name']);
        });

        return $ranked;
    }
}
