<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\CampusResource\Pages;

use App\Filament\Admin\Resources\CampusResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCampuses extends ListRecords
{
    protected static string $resource = CampusResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
