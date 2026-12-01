<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AcademicUnitResource\Pages;

use App\Filament\Admin\Resources\AcademicUnitResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAcademicUnits extends ListRecords
{
    protected static string $resource = AcademicUnitResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
