<?php

declare(strict_types=1);

namespace App\Modules\IAM\Policies;

use App\Modules\IAM\Models\Tenant\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermissionTo('users.view');
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->hasPermissionTo('users.view') || $actor->id === $target->id;
    }

    public function create(User $actor): bool
    {
        return $actor->hasPermissionTo('users.manage');
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->hasPermissionTo('users.manage');
    }

    public function delete(User $actor, User $target): bool
    {
        return false;
    }
}
