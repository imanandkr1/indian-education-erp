<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BoardResource\Pages;

use App\Filament\Admin\Resources\BoardResource;
use Filament\Resources\Pages\EditRecord;

class EditBoard extends EditRecord
{
    protected static string $resource = BoardResource::class;
}
