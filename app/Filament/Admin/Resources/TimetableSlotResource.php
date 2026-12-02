<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Resources\TimetableSlotResource\Pages;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\Academic\Models\Tenant\Subject;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class TimetableSlotResource extends Resource
{
    use InteractsWithCampusScope;

    protected static ?string $model = TimetableSlot::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|UnitEnum|null $navigationGroup = 'Timetable & Attendance';

    protected static ?int $navigationSort = 41;

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return static::applyActiveCampusScope(parent::getEloquentQuery(), 'campus_id');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            static::accessibleCampusSelect('campus_id', 'Campus', required: true)->live(),
            Select::make('academic_session_id')
                ->label('Academic Session')
                ->options(fn (): array => AcademicSession::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->default(fn (): ?int => AcademicSession::query()->where('is_current', true)->value('id'))
                ->live()
                ->required(),
            Select::make('section_id')
                ->label('Section')
                ->options(function (Get $get): array {
                    return Section::query()
                        ->with('academicUnit')
                        ->when($get('campus_id'), fn (Builder $q, $campusId): Builder => $q->where('campus_id', (int) $campusId))
                        ->when($get('academic_session_id'), fn (Builder $q, $sessionId): Builder => $q->where('academic_session_id', (int) $sessionId))
                        ->where('is_active', true)
                        ->get()
                        ->mapWithKeys(fn (Section $s): array => [
                            $s->id => ($s->academicUnit !== null ? $s->academicUnit->name.' - ' : '').$s->name,
                        ])
                        ->all();
                })
                ->searchable()
                ->required(),
            Select::make('subject_id')
                ->label('Subject')
                ->options(fn (): array => Subject::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->required(),
            Select::make('staff_member_id')
                ->label('Teacher (Staff Member)')
                ->options(fn (): array => StaffMember::query()
                    ->where('staff_category', 'teaching')
                    ->where('status', 'active')
                    ->orderBy('full_name')
                    ->pluck('full_name', 'id')
                    ->all())
                ->searchable()
                ->required(),
            Select::make('day_of_week')
                ->options([
                    1 => 'Monday',
                    2 => 'Tuesday',
                    3 => 'Wednesday',
                    4 => 'Thursday',
                    5 => 'Friday',
                    6 => 'Saturday',
                    7 => 'Sunday',
                ])
                ->required(),
            TextInput::make('period_number')
                ->numeric()
                ->minValue(1)
                ->maxValue(20)
                ->required(),
            TimePicker::make('starts_at')->label('Starts At (optional if Period defined in Bell Schedule)')->seconds(false)->nullable(),
            TimePicker::make('ends_at')->label('Ends At (optional if Period defined in Bell Schedule)')->seconds(false)->nullable(),
            TextInput::make('room_code')->label('Room / Lab Code')->maxLength(32)->nullable(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('day_of_week')
            ->columns([
                TextColumn::make('campus.code')->label('Campus')->badge(),
                TextColumn::make('academicSession.session_code')->label('Session'),
                TextColumn::make('section.academicUnit.name')->label('Class'),
                TextColumn::make('section.name')->label('Sec'),
                TextColumn::make('day_of_week')
                    ->label('Day')
                    ->formatStateUsing(fn (int $state): string => match ($state) {
                        1 => 'Mon',
                        2 => 'Tue',
                        3 => 'Wed',
                        4 => 'Thu',
                        5 => 'Fri',
                        6 => 'Sat',
                        7 => 'Sun',
                        default => (string) $state,
                    })
                    ->sortable(),
                TextColumn::make('period_number')->label('Period #')->sortable(),
                TextColumn::make('starts_at')->label('Start'),
                TextColumn::make('ends_at')->label('End'),
                TextColumn::make('subject.name')->label('Subject')->searchable(),
                TextColumn::make('staffMember.full_name')->label('Teacher')->searchable(),
                TextColumn::make('room_code')->label('Room')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('day_of_week')
                    ->options([
                        1 => 'Monday',
                        2 => 'Tuesday',
                        3 => 'Wednesday',
                        4 => 'Thursday',
                        5 => 'Friday',
                        6 => 'Saturday',
                        7 => 'Sunday',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTimetableSlots::route('/'),
            'create' => Pages\CreateTimetableSlot::route('/create'),
            'edit' => Pages\EditTimetableSlot::route('/{record}/edit'),
        ];
    }
}
