<?php

declare(strict_types=1);

namespace App\Modules\Platform\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Models\Tenant\Campus;

class CampusPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('campus.view');
    }

    public function view(User $user, Campus $campus): bool
    {
        return $user->hasPermissionTo('campus.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('campus.manage');
    }

    public function update(User $user, Campus $campus): bool
    {
        return $user->hasPermissionTo('campus.manage');
    }

    public function delete(User $user, Campus $campus): bool
    {
        return false;
    }
}
