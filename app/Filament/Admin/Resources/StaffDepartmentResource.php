<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Resources\StaffDepartmentResource\Pages;
use App\Modules\Staff\Models\Tenant\StaffDepartment;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class StaffDepartmentResource extends Resource
{
    use InteractsWithCampusScope;

    protected static ?string $model = StaffDepartment::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected static string|UnitEnum|null $navigationGroup = 'Staff & Faculty';

    protected static ?int $navigationSort = 36;

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return static::applyActiveCampusScope(parent::getEloquentQuery(), 'campus_id', includeGlobalNull: true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            static::accessibleCampusSelect('campus_id', 'Campus (Optional — blank for all)', required: false),
            TextInput::make('code')->required()->maxLength(32)->unique(ignoreRecord: true),
            TextInput::make('name')->required()->maxLength(120),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('code')->badge()->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('campus.code')->label('Campus')->placeholder('All Campuses')->badge(),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStaffDepartments::route('/'),
            'create' => Pages\CreateStaffDepartment::route('/create'),
            'edit' => Pages\EditStaffDepartment::route('/{record}/edit'),
        ];
    }
}
