<?php

declare(strict_types=1);

namespace App\Modules\Staff\Services;

use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Modules\Staff\Models\Tenant\StaffSubjectAllocation;

/**
 * Read-only Staff summary contract for sibling modules (e.g., Stage 8 Timetable & Substitute Allocator).
 */
class StaffQueryService
{
    /**
     * @return array{id: int, primary_campus_id: int, user_id: int|null, staff_code: string, full_name: string, staff_category: string, status: string}|null
     */
    public function findByUserId(int $userId): ?array
    {
        $staff = StaffMember::query()->where('user_id', $userId)->first();
        if (!$staff instanceof StaffMember) {
            return null;
        }

        return [
            'id' => (int) $staff->id,
            'primary_campus_id' => (int) $staff->primary_campus_id,
            'user_id' => $staff->user_id !== null ? (int) $staff->user_id : null,
            'staff_code' => $staff->staff_code,
            'full_name' => $staff->full_name,
            'staff_category' => $staff->staff_category,
            'status' => $staff->status,
        ];
    }

    /**
     * @return array{id: int, primary_campus_id: int, staff_code: string, full_name: string, staff_category: string, status: string}|null
     */
    public function findSummary(int $staffMemberId): ?array
    {
        $staff = StaffMember::query()->find($staffMemberId);
        if (!$staff instanceof StaffMember) {
            return null;
        }

        return [
            'id' => (int) $staff->id,
            'primary_campus_id' => (int) $staff->primary_campus_id,
            'staff_code' => $staff->staff_code,
            'full_name' => $staff->full_name,
            'staff_category' => $staff->staff_category,
            'status' => $staff->status,
        ];
    }

    /**
     * @return list<array{id: int, staff_code: string, full_name: string, designation: string}>
     */
    public function activeTeachingStaffForCampus(int $campusId): array
    {
        return StaffMember::query()
            ->where('primary_campus_id', $campusId)
            ->where('staff_category', 'teaching')
            ->where('status', 'active')
            ->orderBy('full_name')
            ->get()
            ->map(static fn (StaffMember $row): array => [
                'id' => (int) $row->id,
                'staff_code' => $row->staff_code,
                'full_name' => $row->full_name,
                'designation' => $row->designation,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{
     *     id: int,
     *     staff_code: string,
     *     full_name: string,
     *     designation: string,
     *     subject_ids: list<int>,
     *     section_ids: list<int>
     * }>
     */
    public function activeTeachingStaffWithAllocationsForCampus(int $campusId, int $sessionId): array
    {
        $staffList = StaffMember::query()
            ->with(['subjectAllocations' => static function ($q) use ($sessionId): void {
                $q->where('academic_session_id', $sessionId);
            }])
            ->where('primary_campus_id', $campusId)
            ->where('staff_category', 'teaching')
            ->where('status', 'active')
            ->orderBy('full_name')
            ->get();

        return $staffList->map(static function (StaffMember $staff): array {
            $subjectIds = $staff->subjectAllocations
                ->pluck('subject_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            $sectionIds = $staff->subjectAllocations
                ->pluck('section_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            return [
                'id' => (int) $staff->id,
                'staff_code' => $staff->staff_code,
                'full_name' => $staff->full_name,
                'designation' => $staff->designation,
                'subject_ids' => $subjectIds,
                'section_ids' => $sectionIds,
            ];
        })->values()->all();
    }

    /**
     * @return list<int>
     */
    public function sectionsAllocatedToStaff(int $staffMemberId, int $sessionId): array
    {
        return StaffSubjectAllocation::query()
            ->where('staff_member_id', $staffMemberId)
            ->where('academic_session_id', $sessionId)
            ->pluck('section_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
