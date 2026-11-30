<?php

declare(strict_types=1);

namespace App\Modules\Platform\Policies;

use App\Modules\IAM\Models\Central\PlatformUser;
use App\Modules\Platform\Models\Central\Tenant;

class TenantPolicy
{
    public function viewAny(PlatformUser $user): bool
    {
        return $user->hasRole('super_admin') || $user->hasPermissionTo('platform.tenants.view');
    }

    public function view(PlatformUser $user, Tenant $tenant): bool
    {
        return $this->viewAny($user);
    }

    public function create(PlatformUser $user): bool
    {
        return $user->hasRole('super_admin') || $user->hasPermissionTo('platform.tenants.manage');
    }

    public function update(PlatformUser $user, Tenant $tenant): bool
    {
        return $this->create($user);
    }

    public function delete(PlatformUser $user, Tenant $tenant): bool
    {
        return false;
    }
}
