<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StaffAttendanceResource\Pages;

use App\Filament\Admin\Resources\StaffAttendanceResource;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Modules\TimetableAttendance\Actions\MarkAttendanceAction;
use App\Support\Tenancy\ActiveCampusContext;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;
use Throwable;

class ListStaffAttendanceRecords extends ListRecords
{
    protected static string $resource = StaffAttendanceResource::class;

    #[On('campus-switched')]
    public function refreshOnCampusSwitch(): void
    {
        $this->resetTable();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('markStaffAttendance')
                ->label('Mark Staff Attendance')
                ->icon('heroicon-o-check-circle')
                ->visible(function (): bool {
                    $user = auth('web')->user();

                    return $user instanceof User && $user->hasAnyPermission(['staff.manage', 'attendance.approve']);
                })
                ->schema([
                    Select::make('campus_id')
                        ->label('Campus')
                        ->options(static function (ActiveCampusContext $campusContext): array {
                            $user = auth('web')->user();

                            return $campusContext->accessibleCampuses($user instanceof User ? $user : null)->pluck('name', 'id')->all();
                        })
                        ->default(static function (ActiveCampusContext $campusContext): ?int {
                            $user = auth('web')->user();

                            return $campusContext->getActiveCampusId($user instanceof User ? $user : null);
                        })
                        ->live()
                        ->required(),
                    Select::make('staff_member_id')
                        ->label('Staff Member')
                        ->options(function (Get $get): array {
                            return StaffMember::query()
                                ->when($get('campus_id'), fn (Builder $q, $campusId): Builder => $q->where('primary_campus_id', (int) $campusId))
                                ->where('status', 'active')
                                ->orderBy('full_name')
                                ->pluck('full_name', 'id')
                                ->all();
                        })
                        ->searchable()
                        ->required(),
                    DatePicker::make('attendance_date')->default(now()->toDateString())->required()->native(false),
                    Select::make('status')
                        ->options([
                            'present' => 'Present',
                            'absent' => 'Absent',
                            'half_day' => 'Half Day',
                            'on_leave' => 'On Leave',
                        ])
                        ->default('present')
                        ->required(),
                    TextInput::make('remarks')->maxLength(255)->nullable(),
                ])
                ->action(function (array $data, MarkAttendanceAction $markAction): void {
                    $actor = auth('web')->user();
                    if (!$actor instanceof User) {
                        return;
                    }

                    try {
                        $markAction->markStaffAttendance(
                            campusId: (int) $data['campus_id'],
                            staffMemberId: (int) $data['staff_member_id'],
                            attendanceDate: (string) $data['attendance_date'],
                            status: (string) $data['status'],
                            remarks: isset($data['remarks']) ? (string) $data['remarks'] : null,
                            actorUserId: (int) $actor->id,
                            actorRole: $actor->getRoleNames()->first(),
                        );

                        Notification::make()->title('Staff attendance recorded.')->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
