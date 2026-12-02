<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\TimetableAttendance\Models\Tenant\OfflineSyncBatch;
use App\Support\Tenancy\ActiveCampusContext;

class OfflineSyncBatchPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(['attendance.approve', 'attendance.mark', 'attendance.view']);
    }

    public function view(User $user, ?OfflineSyncBatch $batch = null): bool
    {
        if (!$this->viewAny($user)) {
            return false;
        }

        if ($batch === null) {
            return true;
        }

        if ((int) $batch->user_id !== (int) $user->id && !$user->hasPermissionTo('attendance.approve')) {
            return false;
        }

        return $this->campusContext->userCanAccessCampus((int) $batch->campus_id, $user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ?OfflineSyncBatch $batch = null): bool
    {
        return false;
    }

    public function delete(User $user, ?OfflineSyncBatch $batch = null): bool
    {
        return false;
    }
}
