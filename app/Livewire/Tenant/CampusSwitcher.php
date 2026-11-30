<?php

declare(strict_types=1);

namespace App\Livewire\Tenant;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Services\CampusQueryService;
use App\Support\Tenancy\ActiveCampusContext;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class CampusSwitcher extends Component
{
    public ?int $activeCampusId = null;

    public function mount(ActiveCampusContext $campusContext): void
    {
        $user = auth('web')->user();
        $tenantUser = $user instanceof User ? $user : null;

        $this->activeCampusId = $campusContext->getActiveCampusId($tenantUser);
    }

    public function switchCampus(int $campusId, ActiveCampusContext $campusContext): void
    {
        $user = auth('web')->user();
        $tenantUser = $user instanceof User ? $user : null;

        if ($campusContext->setActiveCampusId($campusId, $tenantUser)) {
            $this->activeCampusId = $campusId;
            $this->dispatch('campus-switched', campusId: $campusId);
        }
    }

    public function render(CampusQueryService $campusQuery): View
    {
        $campuses = tenancy()->initialized ? $campusQuery->activeCampuses() : collect();

        return view('livewire.tenant.campus-switcher', [
            'campuses' => $campuses,
        ]);
    }
}
