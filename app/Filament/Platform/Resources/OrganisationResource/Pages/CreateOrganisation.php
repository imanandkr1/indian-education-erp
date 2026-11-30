<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\OrganisationResource\Pages;

use App\Filament\Platform\Resources\OrganisationResource;
use Filament\Resources\Pages\CreateRecord;

class CreateOrganisation extends CreateRecord
{
    protected static string $resource = OrganisationResource::class;
}
