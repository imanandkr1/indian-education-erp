<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StaffMemberResource\Pages;

use App\Filament\Admin\Resources\StaffMemberResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\On;

class ListStaffMembers extends ListRecords
{
    protected static string $resource = StaffMemberResource::class;

    #[On('campus-switched')]
    public function refreshOnCampusSwitch(): void
    {
        $this->resetTable();
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
