<?php

declare(strict_types=1);

namespace App\Modules\Student\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Services\StudentQueryService;
use App\Support\Tenancy\ActiveCampusContext;

class StudentPolicy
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
        private readonly StudentQueryService $studentQueryService,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('students.view');
    }

    public function view(User $user, ?Student $student = null): bool
    {
        if (!$user->hasPermissionTo('students.view')) {
            return false;
        }

        if ($student === null) {
            return true;
        }

        if ($student->user_id !== null && (int) $student->user_id === (int) $user->id) {
            return true;
        }

        if ($this->studentQueryService->guardianOwnsStudent((int) $user->id, (int) $student->id)) {
            return true;
        }

        if (!$user->hasAnyRole(self::STAFF_ROLES)) {
            return false;
        }

        return $this->campusContext->userCanAccessCampus((int) $student->primary_campus_id, $user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('students.manage');
    }

    public function update(User $user, ?Student $student = null): bool
    {
        if (!$user->hasPermissionTo('students.manage')) {
            return false;
        }

        if ($student !== null) {
            return $this->campusContext->userCanAccessCampus((int) $student->primary_campus_id, $user);
        }

        return true;
    }

    public function delete(User $user, ?Student $student = null): bool
    {
        return false;
    }
}
