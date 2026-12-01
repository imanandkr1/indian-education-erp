<?php

declare(strict_types=1);

namespace App\Modules\Academic\Policies;

use App\Modules\IAM\Models\Tenant\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared RBAC baseline policy for Tenant Academic configuration resources.
 * Maps cleanly to docs/05-role-permission-matrix.md (`academics.view` / `academics.manage`).
 */
abstract class BaseAcademicConfigPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('academics.view');
    }

    public function view(User $user, ?Model $record = null): bool
    {
        return $user->hasPermissionTo('academics.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('academics.manage');
    }

    public function update(User $user, ?Model $record = null): bool
    {
        return $user->hasPermissionTo('academics.manage');
    }

    public function delete(User $user, ?Model $record = null): bool
    {
        return false;
    }
}
