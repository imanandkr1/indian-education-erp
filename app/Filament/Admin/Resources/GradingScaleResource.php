<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\GradingScaleResource\Pages;
use App\Modules\Academic\Models\Tenant\Board;
use App\Modules\Academic\Models\Tenant\GradingScale;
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

class GradingScaleResource extends Resource
{
    protected static ?string $model = GradingScale::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = 'Academic Setup';

    protected static ?int $navigationSort = 16;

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
                ->placeholder('Global / Institution-Wide'),
            TextInput::make('name')->required()->maxLength(120),
            Select::make('scale_type')
                ->options([
                    'percentage_grade' => 'Percentage Grade Scale',
                    'marks_band' => 'Marks Band Scale',
                    'gpa_10' => '10-Point GPA / CGPA Scale',
                ])
                ->default('percentage_grade')
                ->required(),
            Toggle::make('is_default')
                ->label('Default Scale for Board')
                ->default(false),
            Toggle::make('is_active')->default(true),
            Repeater::make('bands')
                ->label('Non-Overlapping Grade Bands (DECIMAL(5,2))')
                ->columnSpanFull()
                ->schema([
                    TextInput::make('min_percentage')->label('Min %')->rule('numeric')->required(),
                    TextInput::make('max_percentage')->label('Max %')->rule('numeric')->required(),
                    TextInput::make('grade_label')->label('Grade')->required()->maxLength(16),
                    TextInput::make('grade_point')->label('Grade Point')->rule('numeric')->nullable(),
                    TextInput::make('remark')->maxLength(80)->nullable(),
                    Toggle::make('is_passing')->default(true),
                ])
                ->columns(6)
                ->minItems(1),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('board.code')->label('Board')->placeholder('Global'),
                TextColumn::make('scale_type')->badge(),
                TextColumn::make('bands_count')->counts('bands')->label('Bands'),
                IconColumn::make('is_default')->label('Default')->boolean(),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGradingScales::route('/'),
            'create' => Pages\CreateGradingScale::route('/create'),
            'edit' => Pages\EditGradingScale::route('/{record}/edit'),
        ];
    }
}
