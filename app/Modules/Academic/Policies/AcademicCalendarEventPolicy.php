<?php

declare(strict_types=1);

namespace App\Modules\Academic\Policies;

use App\Modules\Academic\Models\Tenant\AcademicCalendarEvent;
use App\Modules\IAM\Models\Tenant\User;
use App\Support\Tenancy\ActiveCampusContext;

class AcademicCalendarEventPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('academics.view');
    }

    public function view(User $user, ?AcademicCalendarEvent $event = null): bool
    {
        if (!$user->hasPermissionTo('academics.view')) {
            return false;
        }

        if ($event !== null && $event->campus_id !== null) {
            return $this->campusContext->userCanAccessCampus((int) $event->campus_id, $user);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('academics.manage');
    }

    public function update(User $user, ?AcademicCalendarEvent $event = null): bool
    {
        if (!$user->hasPermissionTo('academics.manage')) {
            return false;
        }

        if ($event !== null && $event->campus_id !== null) {
            return $this->campusContext->userCanAccessCampus((int) $event->campus_id, $user);
        }

        return true;
    }

    public function delete(User $user, ?AcademicCalendarEvent $event = null): bool
    {
        return $this->update($user, $event);
    }
}
