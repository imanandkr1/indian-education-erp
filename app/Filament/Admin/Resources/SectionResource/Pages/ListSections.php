<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SectionResource\Pages;

use App\Filament\Admin\Resources\SectionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\On;

class ListSections extends ListRecords
{
    protected static string $resource = SectionResource::class;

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
