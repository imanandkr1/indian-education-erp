<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BoardResource\Pages;

use App\Filament\Admin\Resources\BoardResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBoards extends ListRecords
{
    protected static string $resource = BoardResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
