<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\CampusResource\Pages;

use App\Filament\Admin\Resources\CampusResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCampus extends CreateRecord
{
    protected static string $resource = CampusResource::class;
}
