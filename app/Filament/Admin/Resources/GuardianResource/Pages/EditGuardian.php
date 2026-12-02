<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\GuardianResource\Pages;

use App\Filament\Admin\Resources\GuardianResource;
use Filament\Resources\Pages\EditRecord;

class EditGuardian extends EditRecord
{
    protected static string $resource = GuardianResource::class;
}
