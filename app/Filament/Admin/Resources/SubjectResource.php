<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\SubjectResource\Pages;
use App\Modules\Academic\Models\Tenant\Board;
use App\Modules\Academic\Models\Tenant\Subject;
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

class SubjectResource extends Resource
{
    protected static ?string $model = Subject::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static string|UnitEnum|null $navigationGroup = 'Academic Setup';

    protected static ?int $navigationSort = 14;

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
                ->nullable(),
            TextInput::make('code')->required()->maxLength(32)->unique(ignoreRecord: true),
            TextInput::make('name')->required()->maxLength(120),
            Select::make('subject_type')
                ->options([
                    'core' => 'Core',
                    'elective' => 'Elective',
                    'language' => 'Language',
                    'co_scholastic' => 'Co-Scholastic',
                    'lab' => 'Laboratory / Practical',
                ])
                ->default('core')
                ->required(),
            Toggle::make('has_theory')->default(true),
            Toggle::make('has_practical')->default(false),
            TextInput::make('credit_hours')->numeric()->minValue(0)->maxValue(99.99)->step(0.5)->nullable(),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('subject_type')->badge(),
                TextColumn::make('board.code')->label('Board')->placeholder('All'),
                IconColumn::make('has_theory')->boolean(),
                IconColumn::make('has_practical')->boolean(),
                TextColumn::make('credit_hours')->placeholder('—'),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSubjects::route('/'),
            'create' => Pages\CreateSubject::route('/create'),
            'edit' => Pages\EditSubject::route('/{record}/edit'),
        ];
    }
}
