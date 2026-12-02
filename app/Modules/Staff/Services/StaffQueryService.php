<?php

declare(strict_types=1);

namespace App\Modules\Staff\Services;

use App\Modules\Staff\Models\Tenant\StaffMember;

/**
 * Read-only Staff summary contract for sibling modules (e.g., Stage 8 Timetable & Substitute Allocator).
 */
class StaffQueryService
{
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
}
