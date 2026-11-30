<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\TenantMigrationRunResource\Pages;

use App\Filament\Platform\Resources\TenantMigrationRunResource;
use App\Modules\Platform\Actions\RunTenantMigrationsAction;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListTenantMigrationRuns extends ListRecords
{
    protected static string $resource = TenantMigrationRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resumePending')
                ->label('Resume All Pending Migrations')
                ->icon('heroicon-o-play')
                ->action(function (RunTenantMigrationsAction $action): void {
                    $exitCode = $action->execute(resume: true);
                    Notification::make()
                        ->title($exitCode === 0 ? 'Resumable tenant migration batch finished cleanly' : 'Some tenants failed — inspect rows')
                        ->status($exitCode === 0 ? 'success' : 'warning')
                        ->send();
                }),
        ];
    }
}
