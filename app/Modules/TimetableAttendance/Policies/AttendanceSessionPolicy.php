<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use App\Support\Tenancy\ActiveCampusContext;

class AttendanceSessionPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('attendance.view');
    }

    public function view(User $user, ?AttendanceSession $session = null): bool
    {
        if (!$user->hasPermissionTo('attendance.view')) {
            return false;
        }

        if ($session !== null) {
            return $this->campusContext->userCanAccessCampus((int) $session->campus_id, $user);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('attendance.mark');
    }

    public function update(User $user, ?AttendanceSession $session = null): bool
    {
        if (!$user->hasPermissionTo('attendance.mark')) {
            return false;
        }

        if ($session !== null) {
            return $this->campusContext->userCanAccessCampus((int) $session->campus_id, $user);
        }

        return true;
    }

    public function finalize(User $user, AttendanceSession $session): bool
    {
        if (!$user->hasAnyPermission(['attendance.mark', 'attendance.approve'])) {
            return false;
        }

        return $this->campusContext->userCanAccessCampus((int) $session->campus_id, $user);
    }

    public function delete(User $user, ?AttendanceSession $session = null): bool
    {
        return false;
    }
}
