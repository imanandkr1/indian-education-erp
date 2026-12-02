<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StaffLeaveRequestResource\Pages;

use App\Filament\Admin\Resources\StaffLeaveRequestResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\On;

class ListStaffLeaveRequests extends ListRecords
{
    protected static string $resource = StaffLeaveRequestResource::class;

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
