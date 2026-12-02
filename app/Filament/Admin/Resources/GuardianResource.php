<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Concerns\InteractsWithPiiReveal;
use App\Filament\Admin\Resources\GuardianResource\Pages;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\PiiRevealService;
use App\Modules\Student\Models\Tenant\Guardian;
use App\Support\Tenancy\ActiveCampusContext;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class GuardianResource extends Resource
{
    use InteractsWithCampusScope;
    use InteractsWithPiiReveal;

    protected static ?string $model = Guardian::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = 'Admissions & Students';

    protected static ?int $navigationSort = 24;

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->withCount('students');

        if (!tenancy()->initialized) {
            return $query;
        }

        $activeCampusId = app(ActiveCampusContext::class)->getActiveCampusId(static::currentTenantUser());
        if ($activeCampusId === null) {
            return $query;
        }

        return $query->where(static function (Builder $nested) use ($activeCampusId): void {
            $nested->whereDoesntHave('students')
                ->orWhereHas('students', static function (Builder $studentQuery) use ($activeCampusId): void {
                    $studentQuery->where('primary_campus_id', $activeCampusId);
                });
        });
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('user_id')
                ->label('Portal User Account')
                ->options(fn (): array => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->nullable(),
            TextInput::make('full_name')->required()->maxLength(160),
            TextInput::make('primary_phone')->required()->maxLength(20)->unique(ignoreRecord: true),
            TextInput::make('alternate_phone')->maxLength(20)->nullable(),
            TextInput::make('email')->email()->maxLength(160)->nullable(),
            TextInput::make('occupation')->maxLength(100)->nullable(),
            TextInput::make('address_line')->maxLength(255)->nullable()->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('full_name')
            ->columns([
                TextColumn::make('full_name')->searchable()->sortable(),
                TextColumn::make('primary_phone')
                    ->label('Phone (Masked)')
                    ->formatStateUsing(fn (?string $state): string => app(PiiRevealService::class)->maskValue('guardian_contact', $state)),
                TextColumn::make('email')
                    ->label('Email (Masked)')
                    ->formatStateUsing(fn (?string $state): string => app(PiiRevealService::class)->maskValue('email', $state)),
                TextColumn::make('students_count')->label('Linked Children')->badge(),
                TextColumn::make('occupation')->placeholder('—'),
            ])
            ->recordActions([
                EditAction::make(),
                static::piiRevealAction(
                    name: 'revealPhone',
                    label: 'View Full Phone',
                    fieldName: 'guardian_contact',
                    displayLabel: 'Guardian Phone',
                    rawValueResolver: static fn (Model $record): ?string => $record instanceof Guardian ? $record->primary_phone : null,
                ),
                static::piiRevealAction(
                    name: 'revealEmail',
                    label: 'View Email',
                    fieldName: 'email',
                    displayLabel: 'Guardian Email',
                    rawValueResolver: static fn (Model $record): ?string => $record instanceof Guardian ? $record->email : null,
                ),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGuardians::route('/'),
            'create' => Pages\CreateGuardian::route('/create'),
            'edit' => Pages\EditGuardian::route('/{record}/edit'),
        ];
    }
}
