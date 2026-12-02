<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Models\Tenant\Campus;
use Illuminate\Database\Eloquent\Collection;

/**
 * Manages the currently selected Campus (`campus_id`) in the authenticated
 * Tenant session for multi-campus navigation and query scoping.
 */
class ActiveCampusContext
{
    private const SESSION_KEY = 'erp_active_campus_id';

    public function getActiveCampusId(?User $user = null): ?int
    {
        if (!tenancy()->initialized) {
            return null;
        }

        $sessionId = session()->get(self::SESSION_KEY);

        if (is_int($sessionId) || (is_string($sessionId) && ctype_digit($sessionId))) {
            $campusId = (int) $sessionId;
            if ($this->userCanAccessCampus($campusId, $user)) {
                return $campusId;
            }
        }

        if ($user && $user->default_campus_id) {
            return (int) $user->default_campus_id;
        }

        $primaryCampus = Campus::query()
            ->where('is_active', true)
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->first();

        return $primaryCampus?->id;
    }

    public function setActiveCampusId(int $campusId, ?User $user = null): bool
    {
        if (!tenancy()->initialized || !$this->userCanAccessCampus($campusId, $user)) {
            return false;
        }

        session()->put(self::SESSION_KEY, $campusId);

        return true;
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    public function userCanAccessCampus(int $campusId, ?User $user = null): bool
    {
        $campusExists = Campus::query()
            ->where('id', $campusId)
            ->where('is_active', true)
            ->exists();

        if (!$campusExists) {
            return false;
        }

        if (!$user) {
            return true;
        }

        // Organisation Admin / School Admin / Principal can switch across all active institution campuses.
        if ($this->isMultiCampusScope($user)) {
            return true;
        }

        if ($user->default_campus_id === $campusId) {
            return true;
        }

        return $user->campuses()->where('campuses.id', $campusId)->exists();
    }

    public function isMultiCampusScope(?User $user = null): bool
    {
        return $user === null || $user->hasAnyRole(['organisation_admin', 'school_admin', 'principal']);
    }

    /**
     * @return Collection<int, Campus>
     */
    public function accessibleCampuses(?User $user = null): Collection
    {
        $query = Campus::query()
            ->where('is_active', true)
            ->orderByDesc('is_primary')
            ->orderBy('name');

        if ($this->isMultiCampusScope($user)) {
            return $query->get();
        }

        $assignedIds = $user->campuses()->pluck('campuses.id')->all();
        if ($user->default_campus_id) {
            $assignedIds[] = (int) $user->default_campus_id;
        }

        return $query->whereIn('id', array_values(array_unique($assignedIds)))->get();
    }
}
