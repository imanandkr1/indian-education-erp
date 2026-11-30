<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\Resources\TenantMigrationRunResource\Pages;
use App\Modules\Platform\Models\Central\TenantMigrationRun;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class TenantMigrationRunResource extends Resource
{
    protected static ?string $model = TenantMigrationRun::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-server-stack';

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('tenant_id')->searchable(),
                TextColumn::make('migration_name')->searchable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('attempt_count')->numeric(),
                TextColumn::make('error_message')->limit(60),
                TextColumn::make('completed_at')->dateTime(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTenantMigrationRuns::route('/'),
        ];
    }
}
