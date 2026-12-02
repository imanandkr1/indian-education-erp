<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AdmissionApplicationResource\Pages;

use App\Filament\Admin\Resources\AdmissionApplicationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\On;

class ListAdmissionApplications extends ListRecords
{
    protected static string $resource = AdmissionApplicationResource::class;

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
