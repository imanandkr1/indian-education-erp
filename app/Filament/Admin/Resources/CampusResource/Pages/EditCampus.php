<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\CampusResource\Pages;

use App\Filament\Admin\Resources\CampusResource;
use Filament\Resources\Pages\EditRecord;

class EditCampus extends EditRecord
{
    protected static string $resource = CampusResource::class;
}
