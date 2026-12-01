<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AcademicCalendarEventResource\Pages;

use App\Filament\Admin\Resources\AcademicCalendarEventResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\On;

class ListAcademicCalendarEvents extends ListRecords
{
    protected static string $resource = AcademicCalendarEventResource::class;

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
