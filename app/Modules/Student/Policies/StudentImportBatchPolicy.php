<?php

declare(strict_types=1);

namespace App\Modules\Student\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Models\Tenant\StudentImportBatch;
use App\Support\Tenancy\ActiveCampusContext;

class StudentImportBatchPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('students.import');
    }

    public function view(User $user, ?StudentImportBatch $batch = null): bool
    {
        if (!$user->hasPermissionTo('students.import')) {
            return false;
        }

        if ($batch !== null) {
            return $this->campusContext->userCanAccessCampus((int) $batch->campus_id, $user);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('students.import');
    }

    public function update(User $user, ?StudentImportBatch $batch = null): bool
    {
        return false;
    }

    public function delete(User $user, ?StudentImportBatch $batch = null): bool
    {
        return false;
    }
}
