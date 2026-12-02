<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;
use App\Support\Tenancy\ActiveCampusContext;

class TimetableSlotPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('timetable.view');
    }

    public function view(User $user, ?TimetableSlot $slot = null): bool
    {
        if (!$user->hasPermissionTo('timetable.view')) {
            return false;
        }

        if ($slot !== null) {
            return $this->campusContext->userCanAccessCampus((int) $slot->campus_id, $user);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('timetable.manage');
    }

    public function update(User $user, ?TimetableSlot $slot = null): bool
    {
        if (!$user->hasPermissionTo('timetable.manage')) {
            return false;
        }

        if ($slot !== null) {
            return $this->campusContext->userCanAccessCampus((int) $slot->campus_id, $user);
        }

        return true;
    }

    public function delete(User $user, ?TimetableSlot $slot = null): bool
    {
        return false;
    }
}
