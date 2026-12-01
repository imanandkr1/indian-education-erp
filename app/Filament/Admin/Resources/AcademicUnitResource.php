<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\AcademicUnitResource\Pages;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Models\Tenant\Board;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class AcademicUnitResource extends Resource
{
    protected static ?string $model = AcademicUnit::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static string|UnitEnum|null $navigationGroup = 'Academic Setup';

    protected static ?string $navigationLabel = 'Classes / Units';

    protected static ?string $modelLabel = 'Class / Academic Unit';

    protected static ?int $navigationSort = 12;

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('board_id')
                ->label('Board')
                ->options(fn (): array => Board::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->nullable()
                ->searchable(),
            Select::make('parent_unit_id')
                ->label('Parent Class / Programme')
                ->options(fn (?AcademicUnit $record): array => AcademicUnit::query()
                    ->when($record !== null, fn ($q) => $q->where('id', '!=', $record->id))
                    ->orderBy('display_order')
                    ->pluck('name', 'id')
                    ->all())
                ->nullable()
                ->searchable(),
            Select::make('unit_type')
                ->options([
                    'class' => 'Class (School)',
                    'programme' => 'Programme (College)',
                    'diploma' => 'Diploma',
                    'certificate' => 'Certificate',
                ])
                ->default('class')
                ->required(),
            TextInput::make('code')->required()->maxLength(32)->unique(ignoreRecord: true),
            TextInput::make('name')->required()->maxLength(100),
            TextInput::make('display_order')->numeric()->minValue(1)->default(1)->required(),
            Toggle::make('is_terminal')->label('Terminal / Passing-Out Stage')->default(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('display_order')
            ->columns([
                TextColumn::make('display_order')->label('#')->sortable(),
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('unit_type')->badge(),
                TextColumn::make('board.code')->label('Board')->placeholder('—'),
                TextColumn::make('parentUnit.name')->label('Parent')->placeholder('—'),
                IconColumn::make('is_terminal')->label('Terminal')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAcademicUnits::route('/'),
            'create' => Pages\CreateAcademicUnit::route('/create'),
            'edit' => Pages\EditAcademicUnit::route('/{record}/edit'),
        ];
    }
}
