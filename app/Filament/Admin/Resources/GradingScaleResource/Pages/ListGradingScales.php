<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\GradingScaleResource\Pages;

use App\Filament\Admin\Resources\GradingScaleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListGradingScales extends ListRecords
{
    protected static string $resource = GradingScaleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
