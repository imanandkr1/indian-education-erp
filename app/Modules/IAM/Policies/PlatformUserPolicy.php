<?php

declare(strict_types=1);

namespace App\Modules\IAM\Policies;

use App\Modules\IAM\Models\Central\PlatformUser;

class PlatformUserPolicy
{
    public function viewAny(PlatformUser $actor): bool
    {
        return $actor->hasRole('super_admin');
    }

    public function view(PlatformUser $actor, PlatformUser $target): bool
    {
        return $actor->hasRole('super_admin') || $actor->id === $target->id;
    }

    public function create(PlatformUser $actor): bool
    {
        return $actor->hasRole('super_admin');
    }

    public function update(PlatformUser $actor, PlatformUser $target): bool
    {
        return $actor->hasRole('super_admin');
    }

    public function delete(PlatformUser $actor, PlatformUser $target): bool
    {
        return false;
    }
}
