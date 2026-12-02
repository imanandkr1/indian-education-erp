<?php

declare(strict_types=1);

namespace App\Modules\Student\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Models\Tenant\AdmissionEnquiry;
use App\Support\Tenancy\ActiveCampusContext;

class AdmissionEnquiryPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('students.view');
    }

    public function view(User $user, ?AdmissionEnquiry $enquiry = null): bool
    {
        if (!$user->hasPermissionTo('students.view')) {
            return false;
        }

        if ($enquiry !== null) {
            return $this->campusContext->userCanAccessCampus((int) $enquiry->campus_id, $user);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('students.manage');
    }

    public function update(User $user, ?AdmissionEnquiry $enquiry = null): bool
    {
        if (!$user->hasPermissionTo('students.manage')) {
            return false;
        }

        if ($enquiry !== null) {
            return $this->campusContext->userCanAccessCampus((int) $enquiry->campus_id, $user);
        }

        return true;
    }

    public function delete(User $user, ?AdmissionEnquiry $enquiry = null): bool
    {
        return false;
    }
}
