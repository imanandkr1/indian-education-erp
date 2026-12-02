<?php

declare(strict_types=1);

namespace App\Modules\Staff\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Support\Tenancy\ActiveCampusContext;

class StaffMemberPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('staff.view');
    }

    public function view(User $user, ?StaffMember $staff = null): bool
    {
        if (!$user->hasPermissionTo('staff.view')) {
            return false;
        }

        if ($staff !== null) {
            if ($staff->user_id !== null && (int) $staff->user_id === (int) $user->id) {
                return true;
            }

            return $this->campusContext->userCanAccessCampus((int) $staff->primary_campus_id, $user);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('staff.manage');
    }

    public function update(User $user, ?StaffMember $staff = null): bool
    {
        if (!$user->hasPermissionTo('staff.manage')) {
            return false;
        }

        if ($staff !== null) {
            return $this->campusContext->userCanAccessCampus((int) $staff->primary_campus_id, $user);
        }

        return true;
    }

    public function delete(User $user, ?StaffMember $staff = null): bool
    {
        return false;
    }
}
