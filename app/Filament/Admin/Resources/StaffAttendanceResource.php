<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Resources\StaffAttendanceResource\Pages;
use App\Modules\TimetableAttendance\Models\Tenant\StaffAttendanceRecord;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class StaffAttendanceResource extends Resource
{
    use InteractsWithCampusScope;

    protected static ?string $model = StaffAttendanceRecord::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'Timetable & Attendance';

    protected static ?int $navigationSort = 44;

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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('attendance_date', 'desc')
            ->columns([
                TextColumn::make('attendance_date')->date()->sortable(),
                TextColumn::make('campus.code')->label('Campus')->badge(),
                TextColumn::make('staffMember.staff_code')->label('Code')->searchable(),
                TextColumn::make('staffMember.full_name')->label('Staff Member')->searchable()->sortable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('remarks')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'present' => 'Present',
                        'absent' => 'Absent',
                        'half_day' => 'Half Day',
                        'on_leave' => 'On Leave',
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStaffAttendanceRecords::route('/'),
        ];
    }
}
