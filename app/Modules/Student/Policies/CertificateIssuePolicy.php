<?php

declare(strict_types=1);

namespace App\Modules\Student\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Models\Tenant\CertificateIssue;
use App\Modules\Student\Services\StudentQueryService;
use App\Support\Tenancy\ActiveCampusContext;

class CertificateIssuePolicy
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
        return $user->hasPermissionTo('certificates.view');
    }

    public function view(User $user, ?CertificateIssue $issue = null): bool
    {
        if (!$user->hasPermissionTo('certificates.view')) {
            return false;
        }

        if ($issue === null) {
            return true;
        }

        if ($this->studentQueryService->guardianOwnsStudent((int) $user->id, (int) $issue->student_id)) {
            return true;
        }

        if ($issue->student()->where('user_id', (int) $user->id)->exists()) {
            return true;
        }

        if (!$user->hasAnyRole(self::STAFF_ROLES)) {
            return false;
        }

        return $this->campusContext->userCanAccessCampus((int) $issue->campus_id, $user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('certificates.issue');
    }

    public function update(User $user, ?CertificateIssue $issue = null): bool
    {
        if (!$user->hasPermissionTo('certificates.issue')) {
            return false;
        }

        if ($issue !== null) {
            return $this->campusContext->userCanAccessCampus((int) $issue->campus_id, $user);
        }

        return true;
    }

    public function delete(User $user, ?CertificateIssue $issue = null): bool
    {
        return false;
    }
}
