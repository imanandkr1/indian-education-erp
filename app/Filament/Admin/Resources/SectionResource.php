<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\SectionResource\Pages;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\IAM\Models\Tenant\User;
use App\Support\Tenancy\ActiveCampusContext;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class SectionResource extends Resource
{
    protected static ?string $model = Section::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string|UnitEnum|null $navigationGroup = 'Academic Setup';

    protected static ?int $navigationSort = 13;

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        if (!tenancy()->initialized) {
            return $query;
        }

        $user = auth('web')->user();
        $tenantUser = $user instanceof User ? $user : null;
        $activeCampusId = app(ActiveCampusContext::class)->getActiveCampusId($tenantUser);

        if ($activeCampusId !== null) {
            $query->where('campus_id', $activeCampusId);
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('campus_id')
                ->label('Campus')
                ->options(function (ActiveCampusContext $campusContext): array {
                    $user = auth('web')->user();
                    $tenantUser = $user instanceof User ? $user : null;

                    return $campusContext->accessibleCampuses($tenantUser)->pluck('name', 'id')->all();
                })
                ->default(function (ActiveCampusContext $campusContext): ?int {
                    $user = auth('web')->user();
                    $tenantUser = $user instanceof User ? $user : null;

                    return $campusContext->getActiveCampusId($tenantUser);
                })
                ->required(),
            Select::make('academic_session_id')
                ->label('Academic Session')
                ->options(fn (): array => AcademicSession::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->default(fn (): ?int => AcademicSession::query()->where('is_current', true)->value('id'))
                ->required(),
            Select::make('academic_unit_id')
                ->label('Class / Unit')
                ->options(fn (): array => AcademicUnit::query()->orderBy('display_order')->pluck('name', 'id')->all())
                ->required()
                ->searchable(),
            TextInput::make('name')->required()->maxLength(40),
            TextInput::make('capacity')->numeric()->minValue(1)->maxValue(500)->nullable(),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('campus.code')->label('Campus')->badge()->sortable(),
                TextColumn::make('academicSession.session_code')->label('Session')->sortable(),
                TextColumn::make('academicUnit.name')->label('Class / Unit')->searchable()->sortable(),
                TextColumn::make('name')->label('Section')->searchable()->sortable(),
                TextColumn::make('capacity')->placeholder('—'),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSections::route('/'),
            'create' => Pages\CreateSection::route('/create'),
            'edit' => Pages\EditSection::route('/{record}/edit'),
        ];
    }
}
