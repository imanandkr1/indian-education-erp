<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\PromotionRuleResource\Pages;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Models\Tenant\PromotionRule;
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

class PromotionRuleResource extends Resource
{
    protected static ?string $model = PromotionRule::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-circle';

    protected static string|UnitEnum|null $navigationGroup = 'Academic Setup';

    protected static ?int $navigationSort = 17;

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('academic_session_id')
                ->label('Academic Session')
                ->options(fn (): array => AcademicSession::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->default(fn (): ?int => AcademicSession::query()->where('is_current', true)->value('id'))
                ->required(),
            Select::make('from_academic_unit_id')
                ->label('From Class / Unit')
                ->options(fn (): array => AcademicUnit::query()->orderBy('display_order')->pluck('name', 'id')->all())
                ->required(),
            Select::make('to_academic_unit_id')
                ->label('To Class / Unit (Blank if Terminal)')
                ->options(fn (): array => AcademicUnit::query()->orderBy('display_order')->pluck('name', 'id')->all())
                ->nullable(),
            TextInput::make('min_attendance_percentage')->label('Min Attendance %')->rule('numeric')->default('75.00')->required(),
            TextInput::make('min_pass_percentage')->label('Min Pass %')->rule('numeric')->default('33.00')->required(),
            Toggle::make('is_auto_promote')->label('Auto-Promote (RTE / Pre-Primary)')->default(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('academicSession.session_code')->label('Session')->sortable(),
                TextColumn::make('fromUnit.name')->label('From')->sortable(),
                TextColumn::make('toUnit.name')->label('To')->placeholder('Alumni / Terminal'),
                TextColumn::make('min_attendance_percentage')->label('Min Att %')->suffix('%'),
                TextColumn::make('min_pass_percentage')->label('Min Pass %')->suffix('%'),
                IconColumn::make('is_auto_promote')->label('Auto')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPromotionRules::route('/'),
            'create' => Pages\CreatePromotionRule::route('/create'),
            'edit' => Pages\EditPromotionRule::route('/{record}/edit'),
        ];
    }
}
