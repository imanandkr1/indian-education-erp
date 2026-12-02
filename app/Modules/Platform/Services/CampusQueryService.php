<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Platform\Models\Tenant\Institution;
use Illuminate\Support\Collection;

class CampusQueryService
{
    /**
     * @return Collection<int, Campus>
     */
    public function activeCampuses(): Collection
    {
        return Campus::query()
            ->where('is_active', true)
            ->orderByDesc('is_primary')
            ->orderBy('name')
            ->get();
    }

    public function getPrimaryCampus(): ?Campus
    {
        return Campus::query()
            ->where('is_active', true)
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->first();
    }

    public function isActiveCampus(int $campusId): bool
    {
        return Campus::query()
            ->where('id', $campusId)
            ->where('is_active', true)
            ->exists();
    }

    public function getInstitutionName(): string
    {
        return (string) (Institution::query()->value('name') ?? 'Institution');
    }
}
