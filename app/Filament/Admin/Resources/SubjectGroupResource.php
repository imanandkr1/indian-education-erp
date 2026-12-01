<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\SubjectGroupResource\Pages;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Models\Tenant\Board;
use App\Modules\Academic\Models\Tenant\Subject;
use App\Modules\Academic\Models\Tenant\SubjectGroup;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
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

class SubjectGroupResource extends Resource
{
    protected static ?string $model = SubjectGroup::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static string|UnitEnum|null $navigationGroup = 'Academic Setup';

    protected static ?string $navigationLabel = 'Subject Groups';

    protected static ?int $navigationSort = 15;

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('academic_unit_id')
                ->label('Class / Unit')
                ->options(fn (): array => AcademicUnit::query()->orderBy('display_order')->pluck('name', 'id')->all())
                ->required()
                ->searchable(),
            Select::make('board_id')
                ->label('Board')
                ->options(fn (): array => Board::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->nullable(),
            TextInput::make('name')->required()->maxLength(120),
            TextInput::make('stream_code')->maxLength(32)->nullable()->placeholder('e.g., CORE, PCM, PCB, COMMERCE'),
            Toggle::make('is_active')->default(true),
            Repeater::make('items')
                ->relationship('items')
                ->label('Mapped Subjects')
                ->columnSpanFull()
                ->schema([
                    Select::make('subject_id')
                        ->label('Subject')
                        ->options(fn (): array => Subject::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                        ->required()
                        ->searchable(),
                    TextInput::make('display_order')->numeric()->minValue(1)->default(1)->required(),
                    Toggle::make('is_mandatory')->default(true),
                ])
                ->columns(3)
                ->minItems(1),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('academicUnit.name')->label('Class / Unit')->sortable()->searchable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('stream_code')->badge()->placeholder('—'),
                TextColumn::make('items_count')->counts('items')->label('Subjects'),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSubjectGroups::route('/'),
            'create' => Pages\CreateSubjectGroup::route('/create'),
            'edit' => Pages\EditSubjectGroup::route('/{record}/edit'),
        ];
    }
}
