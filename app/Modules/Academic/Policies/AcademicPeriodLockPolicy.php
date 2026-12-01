<?php

declare(strict_types=1);

namespace App\Modules\Academic\Policies;

use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\IAM\Models\Tenant\User;
use App\Support\Tenancy\ActiveCampusContext;

class AcademicPeriodLockPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('academics.view');
    }

    public function view(User $user, ?AcademicPeriodLock $lock = null): bool
    {
        if (!$user->hasPermissionTo('academics.view')) {
            return false;
        }

        if ($lock !== null && $lock->campus_id !== null) {
            return $this->campusContext->userCanAccessCampus((int) $lock->campus_id, $user);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('academics.lock_manage');
    }

    public function requestUnlock(User $user, ?AcademicPeriodLock $lock = null): bool
    {
        if (!$user->hasPermissionTo('academics.lock_manage')) {
            return false;
        }

        if ($lock !== null) {
            if (!$lock->is_active) {
                return false;
            }

            if ($lock->campus_id !== null && !$this->campusContext->userCanAccessCampus((int) $lock->campus_id, $user)) {
                return false;
            }
        }

        return true;
    }

    public function update(User $user, ?AcademicPeriodLock $lock = null): bool
    {
        return false;
    }

    public function delete(User $user, ?AcademicPeriodLock $lock = null): bool
    {
        return false;
    }
}
