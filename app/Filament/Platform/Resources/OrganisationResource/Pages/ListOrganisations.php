<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\OrganisationResource\Pages;

use App\Filament\Platform\Resources\OrganisationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOrganisations extends ListRecords
{
    protected static string $resource = OrganisationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
