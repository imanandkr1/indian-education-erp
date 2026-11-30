<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\OrganisationResource\Pages;

use App\Filament\Platform\Resources\OrganisationResource;
use Filament\Resources\Pages\EditRecord;

class EditOrganisation extends EditRecord
{
    protected static string $resource = OrganisationResource::class;
}
