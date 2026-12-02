<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\TimetableSlotResource\Pages;

use App\Filament\Admin\Resources\TimetableSlotResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\On;

class ListTimetableSlots extends ListRecords
{
    protected static string $resource = TimetableSlotResource::class;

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
