<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Resources\StaffLeaveRequestResource\Pages;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Modules\TimetableAttendance\Actions\DecideStaffLeaveAction;
use App\Modules\TimetableAttendance\Models\Tenant\StaffLeaveRequest;
use App\Support\Tenancy\ActiveCampusContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Throwable;
use UnitEnum;

class StaffLeaveRequestResource extends Resource
{
    use InteractsWithCampusScope;

    protected static ?string $model = StaffLeaveRequest::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar';

    protected static string|UnitEnum|null $navigationGroup = 'Timetable & Attendance';

    protected static ?int $navigationSort = 43;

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
            Select::make('staff_member_id')
                ->label('Staff Member')
                ->options(function (ActiveCampusContext $campusContext): array {
                    $user = static::currentTenantUser();
                    $campusIds = $campusContext->accessibleCampuses($user)->pluck('id')->all();

                    return StaffMember::query()
                        ->whereIn('primary_campus_id', $campusIds)
                        ->where('status', 'active')
                        ->orderBy('full_name')
                        ->pluck('full_name', 'id')
                        ->all();
                })
                ->searchable()
                ->required(),
            Select::make('leave_type')
                ->options([
                    'casual' => 'Casual Leave (CL)',
                    'sick' => 'Sick / Medical Leave',
                    'earned' => 'Earned Leave',
                    'duty' => 'On Official Duty',
                ])
                ->default('casual')
                ->required(),
            DatePicker::make('starts_on')->required()->native(false),
            DatePicker::make('ends_on')->required()->native(false),
            Textarea::make('reason')->nullable()->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('campus.code')->label('Campus')->badge(),
                TextColumn::make('staffMember.staff_code')->label('Staff Code'),
                TextColumn::make('staffMember.full_name')->label('Staff Member')->searchable()->sortable(),
                TextColumn::make('leave_type')->badge(),
                TextColumn::make('starts_on')->date()->sortable(),
                TextColumn::make('ends_on')->date(),
                TextColumn::make('status')->badge(),
                TextColumn::make('approvedBy.name')->label('Decided By')->placeholder('Pending'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'approved' => 'Approved',
                        'rejected' => 'Rejected',
                    ]),
            ])
            ->recordActions([
                Action::make('approveLeave')
                    ->label('Approve')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (StaffLeaveRequest $record): bool => $record->status === 'pending'
                        && (static::currentTenantUser()?->can('approve', $record) ?? false))
                    ->schema([
                        Textarea::make('decision_notes')->label('Approval Notes')->nullable(),
                    ])
                    ->action(function (StaffLeaveRequest $record, array $data, DecideStaffLeaveAction $action): void {
                        $actor = static::currentTenantUser();
                        if ($actor === null) {
                            return;
                        }

                        try {
                            $action->approve(
                                leaveRequest: $record,
                                approverUserId: (int) $actor->id,
                                actorRole: $actor->getRoleNames()->first(),
                                notes: isset($data['decision_notes']) ? (string) $data['decision_notes'] : null,
                            );
                            Notification::make()->title("Leave #{$record->id} approved & staff register synced.")->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('rejectLeave')
                    ->label('Reject')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->visible(fn (StaffLeaveRequest $record): bool => $record->status === 'pending'
                        && (static::currentTenantUser()?->can('approve', $record) ?? false))
                    ->schema([
                        Textarea::make('decision_notes')->label('Rejection Reason')->required(),
                    ])
                    ->action(function (StaffLeaveRequest $record, array $data, DecideStaffLeaveAction $action): void {
                        $actor = static::currentTenantUser();
                        if ($actor === null) {
                            return;
                        }

                        try {
                            $action->reject(
                                leaveRequest: $record,
                                approverUserId: (int) $actor->id,
                                actorRole: $actor->getRoleNames()->first(),
                                notes: (string) $data['decision_notes'],
                            );
                            Notification::make()->title("Leave #{$record->id} rejected.")->warning()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStaffLeaveRequests::route('/'),
            'create' => Pages\CreateStaffLeaveRequest::route('/create'),
        ];
    }
}
