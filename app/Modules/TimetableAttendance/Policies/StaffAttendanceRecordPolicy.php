<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\TimetableAttendance\Models\Tenant\StaffAttendanceRecord;
use App\Support\Tenancy\ActiveCampusContext;

class StaffAttendanceRecordPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(['staff.view', 'attendance.view']);
    }

    public function view(User $user, ?StaffAttendanceRecord $record = null): bool
    {
        if (!$this->viewAny($user)) {
            return false;
        }

        if ($record !== null) {
            return $this->campusContext->userCanAccessCampus((int) $record->campus_id, $user);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyPermission(['staff.manage', 'attendance.approve']);
    }

    public function update(User $user, ?StaffAttendanceRecord $record = null): bool
    {
        if (!$user->hasAnyPermission(['staff.manage', 'attendance.approve'])) {
            return false;
        }

        if ($record !== null) {
            return $this->campusContext->userCanAccessCampus((int) $record->campus_id, $user);
        }

        return true;
    }

    public function delete(User $user, ?StaffAttendanceRecord $record = null): bool
    {
        return false;
    }
}
