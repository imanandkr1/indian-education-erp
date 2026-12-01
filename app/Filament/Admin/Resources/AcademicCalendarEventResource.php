<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\AcademicCalendarEventResource\Pages;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Models\Tenant\AcademicCalendarEvent;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Services\AcademicCalendarService;
use App\Modules\IAM\Models\Tenant\User;
use App\Support\Tenancy\ActiveCampusContext;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class AcademicCalendarEventResource extends Resource
{
    protected static ?string $model = AcademicCalendarEvent::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar';

    protected static string|UnitEnum|null $navigationGroup = 'Academic Setup';

    protected static ?string $navigationLabel = 'Academic Calendar';

    protected static ?int $navigationSort = 18;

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
            $query->where(function (Builder $sub) use ($activeCampusId): void {
                $sub->whereNull('campus_id')->orWhere('campus_id', $activeCampusId);
            });
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('academic_session_id')
                ->label('Academic Session')
                ->options(fn (): array => AcademicSession::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->default(fn (): ?int => AcademicSession::query()->where('is_current', true)->value('id'))
                ->required(),
            Select::make('campus_id')
                ->label('Campus (Leave Blank for All Campuses)')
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
                ->nullable()
                ->placeholder('All Campuses (Institution-Wide)'),
            TextInput::make('title')->required()->maxLength(160),
            Select::make('event_type')
                ->options([
                    'holiday' => 'Holiday',
                    'exam_window' => 'Exam Window',
                    'ptm' => 'Parent-Teacher Meeting (PTM)',
                    'event' => 'School Event',
                    'vacation' => 'Vacation / Break',
                ])
                ->required(),
            DatePicker::make('starts_on')->required()->native(false),
            DatePicker::make('ends_on')->required()->native(false),
            Toggle::make('is_instructional_day')->default(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on')
            ->columns([
                TextColumn::make('academicSession.session_code')->label('Session')->sortable(),
                TextColumn::make('campus.code')->label('Campus')->placeholder('All Campuses')->badge(),
                TextColumn::make('title')->searchable()->sortable(),
                TextColumn::make('event_type')->badge()->sortable(),
                TextColumn::make('starts_on')->date()->sortable(),
                TextColumn::make('ends_on')->date(),
                IconColumn::make('is_instructional_day')->label('Instructional')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->using(function (AcademicCalendarEvent $record, AcademicCalendarService $calendarService): void {
                        try {
                            $calendarService->deleteEvent($record);
                        } catch (PeriodLockedException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                            throw $e;
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAcademicCalendarEvents::route('/'),
            'create' => Pages\CreateAcademicCalendarEvent::route('/create'),
            'edit' => Pages\EditAcademicCalendarEvent::route('/{record}/edit'),
        ];
    }
}
