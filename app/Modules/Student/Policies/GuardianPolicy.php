<?php

declare(strict_types=1);

namespace App\Modules\Student\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Models\Tenant\Guardian;
use App\Support\Tenancy\ActiveCampusContext;

class GuardianPolicy
{
    /**
     * @var list<string>
     */
    private const STAFF_ROLES = [
        'organisation_admin',
        'school_admin',
        'principal',
        'academic_coordinator',
        'accountant',
        'class_teacher',
        'subject_teacher',
    ];

    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('students.view');
    }

    public function view(User $user, ?Guardian $guardian = null): bool
    {
        if (!$user->hasPermissionTo('students.view')) {
            return false;
        }

        if ($guardian === null) {
            return true;
        }

        if ($guardian->user_id !== null && (int) $guardian->user_id === (int) $user->id) {
            return true;
        }

        if (!$user->hasAnyRole(self::STAFF_ROLES)) {
            return false;
        }

        $campusIds = $guardian->students()->pluck('primary_campus_id');
        if ($campusIds->isEmpty()) {
            return true;
        }

        return $campusIds->contains(
            fn ($campusId): bool => $this->campusContext->userCanAccessCampus((int) $campusId, $user)
        );
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('students.manage');
    }

    public function update(User $user, ?Guardian $guardian = null): bool
    {
        return $user->hasPermissionTo('students.manage');
    }

    public function delete(User $user, ?Guardian $guardian = null): bool
    {
        return false;
    }
}
