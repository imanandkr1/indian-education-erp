<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Resources\AttendanceSessionResource\Pages;
use App\Filament\Admin\Resources\AttendanceSessionResource\RelationManagers\RecordsRelationManager;
use App\Modules\TimetableAttendance\Actions\MarkAttendanceAction;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section as SchemaSection;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Throwable;
use UnitEnum;

class AttendanceSessionResource extends Resource
{
    use InteractsWithCampusScope;

    protected static ?string $model = AttendanceSession::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-check-badge';

    protected static string|UnitEnum|null $navigationGroup = 'Timetable & Attendance';

    protected static ?int $navigationSort = 45;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return static::applyActiveCampusScope(parent::getEloquentQuery(), 'campus_id');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            SchemaSection::make('Attendance Register Header')
                ->columns(3)
                ->schema([
                    TextEntry::make('campus.code')->label('Campus')->badge(),
                    TextEntry::make('academicSession.session_code')->label('Session'),
                    TextEntry::make('attendance_date')->date(),
                    TextEntry::make('section.academicUnit.name')->label('Class / Unit'),
                    TextEntry::make('section.name')->label('Section'),
                    TextEntry::make('attendance_mode')->label('Mode')->badge(),
                    TextEntry::make('timetableSlot.period_number')->label('Period #')->placeholder('Daily'),
                    TextEntry::make('takenBy.name')->label('Taken By'),
                    IconEntry::make('is_finalized')->label('Finalized (Server-Wins)')->boolean(),
                    TextEntry::make('finalizedBy.name')->label('Finalized By')->placeholder('—'),
                    TextEntry::make('finalized_at')->dateTime()->placeholder('—'),
                    IconEntry::make('is_locked')->label('Period Locked')->boolean(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('attendance_date', 'desc')
            ->columns([
                TextColumn::make('attendance_date')->date()->sortable(),
                TextColumn::make('campus.code')->label('Campus')->badge(),
                TextColumn::make('section.academicUnit.name')->label('Class'),
                TextColumn::make('section.name')->label('Section'),
                TextColumn::make('attendance_mode')->label('Mode')->badge(),
                TextColumn::make('timetableSlot.period_number')->label('Period')->placeholder('Daily'),
                TextColumn::make('records_count')->label('Marks')->counts('records')->numeric(),
                IconColumn::make('is_finalized')->label('Finalized')->boolean(),
                TextColumn::make('takenBy.name')->label('Taken By')->searchable(),
            ])
            ->filters([
                SelectFilter::make('attendance_mode')
                    ->options([
                        'daily' => 'Daily',
                        'period' => 'Period',
                    ]),
                TernaryFilter::make('is_finalized')->label('Finalized'),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('finalize')
                    ->label('Finalize')
                    ->icon('heroicon-o-lock-closed')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (AttendanceSession $record): bool => !$record->is_finalized
                        && (static::currentTenantUser()?->can('attendance.lock') ?? false))
                    ->action(function (AttendanceSession $record, MarkAttendanceAction $markAction): void {
                        $actor = static::currentTenantUser();
                        if ($actor === null) {
                            return;
                        }

                        try {
                            $markAction->finalizeSession(
                                attendanceSession: $record,
                                actorUserId: (int) $actor->id,
                                actorRole: $actor->getRoleNames()->first(),
                            );

                            Notification::make()->title('Attendance register finalized (Server-Wins active).')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RecordsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAttendanceSessions::route('/'),
            'view' => Pages\ViewAttendanceSession::route('/{record}'),
        ];
    }
}
