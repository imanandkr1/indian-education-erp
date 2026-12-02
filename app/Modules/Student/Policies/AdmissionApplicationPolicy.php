<?php

declare(strict_types=1);

namespace App\Modules\Student\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Models\Tenant\AdmissionApplication;
use App\Support\Tenancy\ActiveCampusContext;

class AdmissionApplicationPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('students.view');
    }

    public function view(User $user, ?AdmissionApplication $application = null): bool
    {
        if (!$user->hasPermissionTo('students.view')) {
            return false;
        }

        if ($application !== null) {
            return $this->campusContext->userCanAccessCampus((int) $application->campus_id, $user);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('students.manage');
    }

    public function update(User $user, ?AdmissionApplication $application = null): bool
    {
        if (!$user->hasPermissionTo('students.manage')) {
            return false;
        }

        if ($application !== null) {
            return $this->campusContext->userCanAccessCampus((int) $application->campus_id, $user);
        }

        return true;
    }

    public function verify(User $user, AdmissionApplication $application): bool
    {
        return $this->update($user, $application);
    }

    public function admit(User $user, AdmissionApplication $application): bool
    {
        return $this->update($user, $application);
    }

    public function delete(User $user, ?AdmissionApplication $application = null): bool
    {
        return false;
    }
}
