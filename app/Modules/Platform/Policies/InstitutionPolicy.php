<?php

declare(strict_types=1);

namespace App\Modules\Platform\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Models\Tenant\Institution;

class InstitutionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('institution.view');
    }

    public function view(User $user, Institution $institution): bool
    {
        return $user->hasPermissionTo('institution.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('institution.manage');
    }

    public function update(User $user, Institution $institution): bool
    {
        return $user->hasPermissionTo('institution.manage');
    }

    public function delete(User $user, Institution $institution): bool
    {
        return false;
    }
}
