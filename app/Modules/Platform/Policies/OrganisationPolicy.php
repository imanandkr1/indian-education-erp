<?php

declare(strict_types=1);

namespace App\Modules\Platform\Policies;

use App\Modules\IAM\Models\Central\PlatformUser;
use App\Modules\Platform\Models\Central\Organisation;

class OrganisationPolicy
{
    public function viewAny(PlatformUser $user): bool
    {
        return $user->hasRole('super_admin') || $user->hasPermissionTo('platform.organisations.view');
    }

    public function view(PlatformUser $user, Organisation $organisation): bool
    {
        return $this->viewAny($user);
    }

    public function create(PlatformUser $user): bool
    {
        return $user->hasRole('super_admin') || $user->hasPermissionTo('platform.organisations.manage');
    }

    public function update(PlatformUser $user, Organisation $organisation): bool
    {
        return $this->create($user);
    }

    public function delete(PlatformUser $user, Organisation $organisation): bool
    {
        return false;
    }
}
