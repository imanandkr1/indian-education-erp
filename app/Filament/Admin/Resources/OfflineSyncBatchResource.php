<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Resources\OfflineSyncBatchResource\Pages;
use App\Modules\TimetableAttendance\Models\Tenant\OfflineSyncBatch;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class OfflineSyncBatchResource extends Resource
{
    use InteractsWithCampusScope;

    protected static ?string $model = OfflineSyncBatch::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cloud-arrow-up';

    protected static string|UnitEnum|null $navigationGroup = 'Timetable & Attendance';

    protected static ?int $navigationSort = 46;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return static::applyActiveCampusScope(parent::getEloquentQuery(), 'campus_id');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('synced_at', 'desc')
            ->columns([
                TextColumn::make('client_sync_id')->label('Client Sync UUID')->searchable()->copyable(),
                TextColumn::make('campus.code')->label('Campus')->badge(),
                TextColumn::make('user.name')->label('Teacher / User')->searchable(),
                TextColumn::make('accepted_count')->label('Accepted')->numeric(),
                TextColumn::make('rejected_count')->label('Conflicts')->badge()->color(fn (int $state): string => $state > 0 ? 'danger' : 'success'),
                TextColumn::make('synced_at')->dateTime()->sortable(),
            ])
            ->recordActions([
                Action::make('inspectConflicts')
                    ->label('View Conflicts')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->visible(fn (OfflineSyncBatch $record): bool => (int) $record->rejected_count > 0)
                    ->action(function (OfflineSyncBatch $record): void {
                        Notification::make()
                            ->title("Conflicts for {$record->client_sync_id}")
                            ->body((string) json_encode($record->conflict_details_json ?? []))
                            ->warning()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOfflineSyncBatches::route('/'),
        ];
    }
}
