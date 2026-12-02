<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\TimetableAttendance\Models\Tenant\SubstitutionAssignment;
use App\Support\Tenancy\ActiveCampusContext;

class SubstitutionAssignmentPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(['timetable.view', 'substitution.manage']);
    }

    public function view(User $user, ?SubstitutionAssignment $assignment = null): bool
    {
        if (!$this->viewAny($user)) {
            return false;
        }

        if ($assignment !== null) {
            return $this->campusContext->userCanAccessCampus((int) $assignment->campus_id, $user);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('substitution.manage');
    }

    public function update(User $user, ?SubstitutionAssignment $assignment = null): bool
    {
        if (!$user->hasPermissionTo('substitution.manage')) {
            return false;
        }

        if ($assignment !== null) {
            return $this->campusContext->userCanAccessCampus((int) $assignment->campus_id, $user);
        }

        return true;
    }

    public function delete(User $user, ?SubstitutionAssignment $assignment = null): bool
    {
        return false;
    }
}
