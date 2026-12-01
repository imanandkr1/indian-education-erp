<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SubjectGroupResource\Pages;

use App\Filament\Admin\Resources\SubjectGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSubjectGroups extends ListRecords
{
    protected static string $resource = SubjectGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
