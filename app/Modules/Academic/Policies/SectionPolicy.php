<?php

declare(strict_types=1);

namespace App\Modules\Academic\Policies;

use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\IAM\Models\Tenant\User;
use App\Support\Tenancy\ActiveCampusContext;

class SectionPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('academics.view');
    }

    public function view(User $user, ?Section $section = null): bool
    {
        if (!$user->hasPermissionTo('academics.view')) {
            return false;
        }

        if ($section !== null) {
            return $this->campusContext->userCanAccessCampus((int) $section->campus_id, $user);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('academics.manage');
    }

    public function update(User $user, ?Section $section = null): bool
    {
        if (!$user->hasPermissionTo('academics.manage')) {
            return false;
        }

        if ($section !== null) {
            return $this->campusContext->userCanAccessCampus((int) $section->campus_id, $user);
        }

        return true;
    }

    public function delete(User $user, ?Section $section = null): bool
    {
        return false;
    }
}
