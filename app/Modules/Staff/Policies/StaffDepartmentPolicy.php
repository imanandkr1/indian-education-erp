<?php

declare(strict_types=1);

namespace App\Modules\Staff\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Staff\Models\Tenant\StaffDepartment;
use App\Support\Tenancy\ActiveCampusContext;

class StaffDepartmentPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('staff.view');
    }

    public function view(User $user, ?StaffDepartment $department = null): bool
    {
        if (!$user->hasPermissionTo('staff.view')) {
            return false;
        }

        if ($department !== null && $department->campus_id !== null) {
            return $this->campusContext->userCanAccessCampus((int) $department->campus_id, $user);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('staff.manage');
    }

    public function update(User $user, ?StaffDepartment $department = null): bool
    {
        if (!$user->hasPermissionTo('staff.manage')) {
            return false;
        }

        if ($department !== null && $department->campus_id !== null) {
            return $this->campusContext->userCanAccessCampus((int) $department->campus_id, $user);
        }

        return true;
    }

    public function delete(User $user, ?StaffDepartment $department = null): bool
    {
        return false;
    }
}
