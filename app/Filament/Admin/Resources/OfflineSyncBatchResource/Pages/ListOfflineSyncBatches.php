<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\OfflineSyncBatchResource\Pages;

use App\Filament\Admin\Resources\OfflineSyncBatchResource;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\On;

class ListOfflineSyncBatches extends ListRecords
{
    protected static string $resource = OfflineSyncBatchResource::class;

    #[On('campus-switched')]
    public function refreshOnCampusSwitch(): void
    {
        $this->resetTable();
    }
}
