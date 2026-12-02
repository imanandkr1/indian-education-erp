<?php

declare(strict_types=1);

namespace App\Modules\Student\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Models\Tenant\SessionRolloverBatch;
use App\Support\Tenancy\ActiveCampusContext;

class SessionRolloverPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('rollover.execute');
    }

    public function view(User $user, ?SessionRolloverBatch $batch = null): bool
    {
        if (!$user->hasPermissionTo('rollover.execute')) {
            return false;
        }

        if ($batch !== null && $batch->campus_id !== null) {
            return $this->campusContext->userCanAccessCampus((int) $batch->campus_id, $user);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('rollover.execute');
    }

    public function update(User $user, ?SessionRolloverBatch $batch = null): bool
    {
        return false;
    }

    public function delete(User $user, ?SessionRolloverBatch $batch = null): bool
    {
        return false;
    }
}
