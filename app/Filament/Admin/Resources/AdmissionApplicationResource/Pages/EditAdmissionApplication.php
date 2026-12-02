<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AdmissionApplicationResource\Pages;

use App\Filament\Admin\Resources\AdmissionApplicationResource;
use Filament\Resources\Pages\EditRecord;

class EditAdmissionApplication extends EditRecord
{
    protected static string $resource = AdmissionApplicationResource::class;
}
